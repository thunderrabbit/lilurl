<?php /* tests.php ( checks for the parts of lilURL that need no database ) */

// run from the command line:  php tests.php

if ( PHP_SAPI != 'cli' )
{
	exit;
}

require_once 'includes/lilurl.php';

$failures = 0;

function check($what, $expected, $actual)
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

echo $failures ? "\n$failures FAILED\n" : "\nall ok\n";
exit($failures ? 1 : 0);
