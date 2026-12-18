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

echo $failures ? "\n$failures FAILED\n" : "\nall ok\n";
exit($failures ? 1 : 0);
