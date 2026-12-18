<?php /* tests.php ( checks for the parts of lilURL that need no database ) */

declare(strict_types=1);

// run from the command line:  php tests.php

if ( PHP_SAPI != 'cli' )
{
	exit;
}

require_once 'includes/lilurl.php';

$failures = 0;

function check(string $what, mixed $expected, mixed $actual): void
{
	global $failures;

	if ( $expected === $actual )
	{
		echo "ok   $what\n";
	}
	else
	{
		$failures++;
		echo "FAIL $what: expected ".var_export($expected, true).', got '.var_export($actual, true)."\n";
	}
}

// ids are letters and digits, nothing else
check('plain id',            true,  lilURL::is_valid_id('abc123'));
check('upper case id',       true,  lilURL::is_valid_id('Art'));
check('empty id',            false, lilURL::is_valid_id(''));
check('id with a tag',       false, lilURL::is_valid_id('<b>x</b>'));
check('id with a quote',     false, lilURL::is_valid_id('a"b'));
check('id with a dot',       false, lilURL::is_valid_id('index.php'));
check('id with a newline',   false, lilURL::is_valid_id("abc\n"));
check('id that is no string', false, lilURL::is_valid_id(false));

// the id is the last part of the path; a query string is not part of it
check('id from a short link',        'abc', lilURL::id_from_uri('/abc'));
check('id with a query string',      'abc', lilURL::id_from_uri('/abc?fbclid=IwAR0x'));
check('id in a subdirectory',        'abc', lilURL::id_from_uri('/lil/abc?x=1/2'));
check('no id at the site root',      '',    lilURL::id_from_uri('/'));
check('no id at the root with query', '',   lilURL::id_from_uri('/?id'));
check('no id in an empty address',   '',    lilURL::id_from_uri(''));

// an allowed string is a host and the start of a path, not text to find anywhere
$art = ['robnugen.com/wiki/Art'];
check('url on the allowed host',       true,  lilURL::url_is_allowed('https://robnugen.com/wiki/Art:Maze', $art));
check('url on a subdomain',            true,  lilURL::url_is_allowed('https://art.robnugen.com/wiki/Art:Maze', $art));
check('host in upper case',            true,  lilURL::url_is_allowed('https://ART.RobNugen.com/wiki/Art:Maze', $art));
check('wrong path on the right host',  false, lilURL::url_is_allowed('https://art.robnugen.com/w/index.php', $art));
check('string hidden in a query',      false, lilURL::url_is_allowed('https://evil.example/?robnugen.com/wiki/Art', $art));
check('string hidden in a path',       false, lilURL::url_is_allowed('https://evil.example/robnugen.com/wiki/Art', $art));
check('host that only ends the same',  false, lilURL::url_is_allowed('https://evilrobnugen.com/wiki/Art', $art));
check('allowed host as a user name',   false, lilURL::url_is_allowed('https://robnugen.com@evil.example/wiki/Art', $art));
check('backslash before the host',     false, lilURL::url_is_allowed('https://evil.example\\@robnugen.com/wiki/Art', $art));
check('not a url at all',              false, lilURL::url_is_allowed('robnugen.com/wiki/Art', $art));
check('host alone allows any path',    true,  lilURL::url_is_allowed('https://www.mydomain.com/anything', ['mydomain.com']));
check('host and slash allows any path', true, lilURL::url_is_allowed('https://mydomain.com/anything', ['mydomain.com/']));
check('second string in the list',     true,  lilURL::url_is_allowed('https://b.example/x', ['a.example/', 'b.example/']));
check('empty list allows everything',  true,  lilURL::url_is_allowed('https://evil.example/', []));

// an allowed protocol is how the url has to start
check('https when https is allowed',   true,  lilURL::protocol_is_allowed('https://a.example/', ['https:']));
check('upper case protocol',           true,  lilURL::protocol_is_allowed('HTTPS://a.example/', ['https:']));
check('http when only https is',       false, lilURL::protocol_is_allowed('http://a.example/', ['https:']));
check('javascript: is never listed',   false, lilURL::protocol_is_allowed('javascript:alert(1)', ['http:', 'https:']));
check('second protocol in the list',   true,  lilURL::protocol_is_allowed('http://a.example/', ['https:', 'http:']));
check('empty list allows any protocol', true, lilURL::protocol_is_allowed('ftp://a.example/', []));

// making a new lil' URL takes the password whose hash is in conf.php
$hash = password_hash('correct horse', PASSWORD_BCRYPT, ['cost' => 4]);
check('the right password',            true,  lilURL::password_is_right('correct horse', $hash));
check('a wrong password',              false, lilURL::password_is_right('correct horsf', $hash));
check('no password',                   false, lilURL::password_is_right('', $hash));
check('no password field at all',      false, lilURL::password_is_right(null, $hash));
check('password sent as password[]=x', false, lilURL::password_is_right(false, $hash));
check('no hash set, any password',     false, lilURL::password_is_right('correct horse', ''));
check('no hash set, no password',      false, lilURL::password_is_right('', ''));
check('a hash that is not a hash',     false, lilURL::password_is_right('correct horse', 'correct horse'));

// automatic ids count up through 0-9 then a-z, like an odometer
foreach ( [
	'0' => '1', '8' => '9', '9' => 'a', 'a' => 'b', 'y' => 'z', 'z' => '00',
	'09' => '0a', '0z' => '10', '19' => '1a', 'az' => 'b0', 'zz' => '000',
	'z9' => 'za', 'zzz' => '0000', '1zz' => '200', 'c16' => 'c17', '9z' => 'a0', '99' => '9a',
] as $id => $after )
{
	check("id after $id", $after, lilURL::id_after((string) $id));
}
check('id after a character that is not a digit', 'b0', lilURL::id_after('aZ'));

echo $failures ? "\n$failures FAILED\n" : "\nall ok\n";
exit($failures ? 1 : 0);
