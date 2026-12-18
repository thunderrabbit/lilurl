<?php /* lilurl.php ( lilURL class file ) */

class lilURL
{
	private $mysqli;

	// constructor
	function __construct()
	{
		// open mysql connection (a failure throws or returns false: see query() below)
		try
		{
			$this->mysqli = mysqli_connect(MYSQL_HOST, MYSQL_USER, MYSQL_PASS, MYSQL_DB);
		}
		catch ( mysqli_sql_exception $e )
		{
			$this->mysqli = false;
		}

		if ( !$this->mysqli )
		{
			die('Could not connect to database');
		}
	}

	// true if $id is the kind of id lilURL hands out: letters and digits only
	static function is_valid_id($id)
	{
		return is_string($id) && preg_match('/^[a-zA-Z0-9]+$/D', $id) === 1;
	}

	// the id asked for by a mod_rewrite style address such as /abc?from=mail
	// (the last part of the path; whatever follows a ? is not part of the id)
	static function id_from_uri($uri)
	{
		$path = explode('?', $uri, 2)[0];
		$parts = explode('/', $path);

		return $parts[count($parts) - 1];
	}

	// true if $url may be shortened, going by the $allowed_strings in conf.php
	//
	// each allowed string is a host, optionally followed by the start of a path:
	// 'mydomain.com/wiki/' allows https://mydomain.com/wiki/Page and
	// https://www.mydomain.com/wiki/Page, and nothing on any other host.
	// (looking for the string anywhere in the url is not enough:
	//  https://elsewhere.example/?mydomain.com/wiki/ contains it too)
	static function url_is_allowed($url, $allowed_strings)
	{
		// no strings to check, so don't worry
		if ( !count($allowed_strings) )
		{
			return true;
		}

		// browsers read a backslash as /, which moves the host; and user@host hides the real one
		$parts = parse_url($url);
		if ( !is_array($parts) || !isset($parts['host']) || isset($parts['user']) || strpos($url, '\\') !== false )
		{
			return false;
		}

		$host = strtolower($parts['host']);
		$path = strtolower(isset($parts['path']) ? $parts['path'] : '/');

		foreach ( $allowed_strings as $as )
		{
			$as = strtolower($as);
			$slash = strpos($as, '/');
			$as_host = ($slash === false) ? $as : substr($as, 0, $slash);
			$as_path = ($slash === false) ? '/' : substr($as, $slash);

			$host_ok = ($host == $as_host || str_ends_with($host, '.'.$as_host));

			if ( $host_ok && str_starts_with($path, $as_path) )
			{
				return true;
			}
		}

		return false;
	}

	// run a query as a prepared statement, with one of $values for each ? in it:
	// the values travel apart from the SQL, so nothing in them can be read as SQL.
	// returns the rows found (or true, for an INSERT), or false if the query failed
	//
	// (mysqli reports a failure by throwing, unless whatever loaded this class turned
	//  that off, as MediaWiki does; then it returns false.  Both end up as false here)
	private function query($q, $values = array())
	{
		try
		{
			return mysqli_execute_query($this->mysqli, $q, $values);
		}
		catch ( mysqli_sql_exception $e )
		{
			error_log('lilURL: '.$e->getMessage());
			return false;
		}
	}

	// return the first column of the first row a query finds (or -1 if it finds none)
	private function first_value($q, $values = array())
	{
		$result = $this->query($q, $values);
		$row = $result ? mysqli_fetch_row($result) : null;

		return $row ? $row[0] : -1;
	}

	// return the id for a given url (or -1 if the url doesn't exist)
	function get_id($url)
	{
		return $this->first_value('SELECT id FROM '.URL_TABLE.' WHERE (url=?)', array($url));
	}

	// return the url for a given id (or -1 if the id doesn't exist)
	function get_url($id)
	{
		return $this->first_value('SELECT url FROM '.URL_TABLE.' WHERE (id=?)', array($id));
	}
	
	// add a url to the database
	function add_url($url, $manual_id = NULL, &$msg = NULL)	{
		// check to see if the url's already in there
		$existing_id = $this->get_id($url);
		
		// if it is, return true
		if ( $existing_id != -1 ) {
			$msg = "That URL already has a lil' URL:";
			return true;
		} else {
		        // otherwise, put it in
		
			if($manual_id) {
				if($this->get_url($manual_id) == -1) {
					$manual = 'true';
				} else {
					$msg = $manual_id . " already used in DB.";
					$manual = 'false';
				}
			} else {
				$manual = 'false';
			}

			// according to what happened above, test to see if we will use the user-provided manual_id or not
			if($manual == 'true') {
				$new_id = $manual_id;
			} else {
				$new_id = $this->get_next_id();
			}

			$q = 'INSERT INTO '.URL_TABLE.' (id, url, manual, date) VALUES (?, ?, ?, NOW())';

			return $this->query($q, array($new_id, $url, $manual));
		}
	}

	// return the most recent id (or -1 if no ids exist)
	function get_last_id()
	{	
		return $this->first_value('SELECT id FROM '.URL_TABLE.' where manual = "false" ORDER BY date DESC   LIMIT 1');
	}	

	// return the next id
	function get_next_id($last_id = NULL)
	{

		// if the last id is NULL(not sent), then look to DB
		if($last_id == NULL) {
			$last_id = $this->get_Last_id();
		}

		// if the last id is -1 (non-existant), start at the begining with 0
		if ( $last_id == -1 ) {
			$next_id = 0;
		} else {
			// loop through the id string until we find a character to increment
			for ( $x = 1; $x <= strlen($last_id); $x++ )
			{
				$pos = strlen($last_id) - $x;

				if ( $last_id[$pos] != 'z' )
				{
					$next_id = $this->increment_id($last_id, $pos);
					break; // <- kill the for loop once we've found our char
				}
			}

			// if every character was already at its max value (z),
			// append another character to the string
			if ( !isSet($next_id) )
			{
				$next_id = $this->append_id($last_id);
			}
		}

		// check to see if the $next_id we made already exists, and if it does, 
		// loop the function until we find one that doesn't
		//
		// (this is basically a failsafe to get around the potential dangers of
		//  my kludgey use of a timestamp to pick the most recent id)

		$next_id = (string) $next_id;

		if ( $this->get_url($next_id) != -1 ) {
			$next_id = $this->get_next_id($next_id);
		}

		return $next_id;
	}

	// make every character in the string 0, and then add an additional 0 to that
	function append_id($id)
	{
		for ( $x = 0; $x < strlen($id); $x++ ) {
			$id[$x] = 0;
		}

		$id .= 0;

		return $id;
	}

	// increment a character to the next alphanumeric value and return the modified id
	function increment_id($id, $pos)
	{		
		$char = $id[$pos];
		
		// add 1 to numeric values
		if ( is_numeric($char) )
		{
			if ( $char < 9 )
			{
				$new_char = $char + 1;
			}
			else // if we're at 9, it's time to move to the alphabet
			{
				$new_char = 'a';
			}
		}
		else // move it up the alphabet
		{
			$new_char = chr(ord($char) + 1);
		}

		$id[$pos] = $new_char;
		
		// set all characters after the one we're modifying to 0
		if ( $pos != (strlen($id) - 1) )
		{
			for ( $x = ($pos + 1); $x < strlen($id); $x++ )
			{
				$id[$x] = 0;
			}
		}

		return $id;
	}

}

function print_rob($what)
{
	echo "<pre>";
	print_r($what);
	echo "</pre>";
}
