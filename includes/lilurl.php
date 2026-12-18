<?php /* lilurl.php ( lilURL class file ) */

declare(strict_types=1);

class lilURL
{
	// what get_id(), get_url() and get_last_id() answer when there is nothing to find
	public const int NOT_FOUND = -1;

	// an id is letters and digits, nothing else
	private const string ID_PATTERN = '/^[a-zA-Z0-9]+$/D';

	// the characters an automatic id counts through, in order
	private const string DIGITS = '0123456789abcdefghijklmnopqrstuvwxyz';

	private readonly mysqli $mysqli;

	public function __construct()
	{
		// open mysql connection (a failure throws or returns false: see query() below)
		try
		{
			$mysqli = mysqli_connect(MYSQL_HOST, MYSQL_USER, MYSQL_PASS, MYSQL_DB);
		}
		catch ( mysqli_sql_exception )
		{
			$mysqli = false;
		}

		if ( !$mysqli )
		{
			die('Could not connect to database');
		}

		$this->mysqli = $mysqli;
	}

	// true if $id is the kind of id lilURL hands out: letters and digits only
	public static function is_valid_id(mixed $id): bool
	{
		return is_string($id) && preg_match(self::ID_PATTERN, $id) === 1;
	}

	// the id asked for by a mod_rewrite style address such as /abc?from=mail
	// (the last part of the path; whatever follows a ? is not part of the id)
	public static function id_from_uri(string $uri): string
	{
		$path = explode('?', $uri, 2)[0];
		$parts = explode('/', $path);

		return $parts[count($parts) - 1];
	}

	// true if $password is the one that $hash (made by password_hash) was made from.
	// with no hash there is no right password: nobody may make a new lil' URL
	public static function password_is_right(mixed $password, string $hash): bool
	{
		return $hash !== '' && is_string($password) && password_verify($password, $hash);
	}

	// true if $url starts with one of the $allowed_protocols in conf.php, such as 'https:'
	// (an empty list allows every protocol)
	public static function protocol_is_allowed(string $url, array $allowed_protocols): bool
	{
		if ( !$allowed_protocols )
		{
			return true;
		}

		foreach ( $allowed_protocols as $ap )
		{
			if ( str_starts_with(strtolower($url), strtolower($ap)) )
			{
				return true;
			}
		}

		return false;
	}

	// true if $url may be shortened, going by the $allowed_strings in conf.php
	//
	// each allowed string is a host, optionally followed by the start of a path:
	// 'mydomain.com/wiki/' allows https://mydomain.com/wiki/Page and
	// https://www.mydomain.com/wiki/Page, and nothing on any other host.
	// (looking for the string anywhere in the url is not enough:
	//  https://elsewhere.example/?mydomain.com/wiki/ contains it too)
	public static function url_is_allowed(string $url, array $allowed_strings): bool
	{
		// no strings to check, so don't worry
		if ( !$allowed_strings )
		{
			return true;
		}

		// browsers read a backslash as /, which moves the host; and user@host hides the real one
		$parts = parse_url($url);
		if ( !is_array($parts) || !isset($parts['host']) || isset($parts['user']) || str_contains($url, '\\') )
		{
			return false;
		}

		$host = strtolower($parts['host']);
		$path = strtolower($parts['path'] ?? '/');

		foreach ( $allowed_strings as $as )
		{
			$as = strtolower($as);
			$slash = strpos($as, '/');
			$as_host = ($slash === false) ? $as : substr($as, 0, $slash);
			$as_path = ($slash === false) ? '/' : substr($as, $slash);

			$host_ok = ($host === $as_host || str_ends_with($host, '.'.$as_host));

			if ( $host_ok && str_starts_with($path, $as_path) )
			{
				return true;
			}
		}

		return false;
	}

	// the id that comes after $id.  Each character counts up through 0-9 and then
	// a-z, and the id works like an odometer: after z comes 00, after 0z comes 10.
	// (a character that is neither is treated as z: it rolls over to 0)
	public static function id_after(string $id): string
	{
		for ( $pos = strlen($id) - 1; $pos >= 0; $pos-- )
		{
			$digit = strpos(self::DIGITS, $id[$pos]);

			if ( $digit !== false && $digit < strlen(self::DIGITS) - 1 )
			{
				// count this character up one, and set every one after it back to 0
				return substr($id, 0, $pos).self::DIGITS[$digit + 1].str_repeat('0', strlen($id) - $pos - 1);
			}
		}

		// every character was already at z, so start again one character longer
		return str_repeat('0', strlen($id) + 1);
	}

	// run a query as a prepared statement, with one of $values for each ? in it:
	// the values travel apart from the SQL, so nothing in them can be read as SQL.
	// returns the rows found (or true, for an INSERT), or false if the query failed
	//
	// (mysqli reports a failure by throwing, unless whatever loaded this class turned
	//  that off, as MediaWiki does; then it returns false.  Both end up as false here)
	private function query(string $q, array $values = []): mysqli_result|bool
	{
		try
		{
			return $this->mysqli->execute_query($q, $values);
		}
		catch ( mysqli_sql_exception $e )
		{
			error_log('lilURL: '.$e->getMessage());
			return false;
		}
	}

	// return the first column of the first row a query finds (or -1 if it finds none)
	private function first_value(string $q, array $values = []): string|int
	{
		$result = $this->query($q, $values);
		$row = ($result instanceof mysqli_result) ? $result->fetch_row() : null;

		return $row ? (string) $row[0] : self::NOT_FOUND;
	}

	// return the id for a given url (or -1 if the url doesn't exist)
	public function get_id(string $url): string|int
	{
		return $this->first_value('SELECT id FROM '.URL_TABLE.' WHERE (url=?)', [$url]);
	}

	// return the url for a given id (or -1 if the id doesn't exist)
	public function get_url(string $id): string|int
	{
		return $this->first_value('SELECT url FROM '.URL_TABLE.' WHERE (id=?)', [$id]);
	}

	// add a url to the database, under $manual_id if that is given and still free.
	// $msg is set when there is something to tell the user even though it worked
	public function add_url(string $url, ?string $manual_id = null, ?string &$msg = null): bool
	{
		// if the url's already in there, there is nothing to add
		if ( $this->get_id($url) !== self::NOT_FOUND )
		{
			$msg = "That URL already has a lil' URL:";
			return true;
		}

		// use the user-provided id only if nothing else has it
		$manual = false;

		if ( $manual_id !== null && $manual_id !== '' )
		{
			if ( $this->get_url($manual_id) === self::NOT_FOUND )
			{
				$manual = true;
			}
			else
			{
				$msg = $manual_id.' already used in DB.';
			}
		}

		$new_id = $manual ? $manual_id : $this->get_next_id();

		$q = 'INSERT INTO '.URL_TABLE.' (id, url, manual, date) VALUES (?, ?, ?, NOW())';

		return $this->query($q, [$new_id, $url, $manual ? 'true' : 'false']) === true;
	}

	// return the most recent id that lilURL picked itself (or -1 if there is none)
	public function get_last_id(): string|int
	{
		return $this->first_value('SELECT id FROM '.URL_TABLE.' WHERE manual = ? ORDER BY date DESC LIMIT 1', ['false']);
	}

	// return the next id lilURL would pick
	public function get_next_id(): string
	{
		$last_id = $this->get_last_id();

		// with no ids yet, start at the beginning with 0
		$next_id = ($last_id === self::NOT_FOUND) ? '0' : self::id_after((string) $last_id);

		// if the id we made already exists, keep counting until we find one that doesn't
		//
		// (this is basically a failsafe to get around the potential dangers of
		//  my kludgey use of a timestamp to pick the most recent id)
		while ( $this->get_url($next_id) !== self::NOT_FOUND )
		{
			$next_id = self::id_after($next_id);
		}

		return $next_id;
	}

}

function print_rob(mixed $what): void
{
	echo '<pre>';
	print_r($what);
	echo '</pre>';
}
