<?php /* index.php ( lilURL implementation ) */

declare(strict_types=1);

// this folder is all the web server serves; everything else lives one level up
require_once __DIR__.'/../includes/conf.php'; // <- site-specific settings
require_once __DIR__.'/../includes/lilurl.php'; // <- lilURL class file

// ask the browser to be strict with whatever this script sends:
// take the content type as given, instead of guessing at it
header('X-Content-Type-Options: nosniff');
// never show this page inside a frame, where another site could
// lay its own page over the form and borrow the visitor's clicks and typing
header('X-Frame-Options: DENY');
// load and run nothing but what this page needs: its own inline style, a favicon,
// and forms that post back here.  No script at all, so one that sneaks in can't run
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; "
	."form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

// make text safe to print inside the page
function h(string|int $text): string
{
	return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// a message for the top of the page.  $html is printed as it is, so h() anything in it
function message(string $class, string $html): string
{
	return '<p class="'.$class.'">'.$html.'</p>';
}

$lilurl = new lilURL();
$msg = '';

// the hash of the password that making a new lil' URL takes.  A conf.php from
// before 0.1.6 doesn't have one, and without one nobody can make a new lil' URL
$password_hash = defined('CREATE_PASSWORD_HASH') ? CREATE_PASSWORD_HASH : '';

// this script's own address.  (not PHP_SELF: that also carries anything
// a visitor adds after index.php/, and it is printed into the forms below)
$self = $_SERVER['SCRIPT_NAME'];

// if the form has been submitted
if ( isset($_POST['longurl']) )
{
	// (a field sent as longurl[]=x arrives as something other than a string)
	$longurl = filter_input(INPUT_POST, 'longurl', FILTER_VALIDATE_URL);
	$longurl = is_string($longurl) ? trim($longurl) : '';

	// an empty id means "pick the next one for me"
	$manual_id = filter_input(INPUT_POST, 'manual_id');
	$manual_id = is_string($manual_id) ? trim($manual_id) : '';

	// errorcheckin': the first thing wrong with what was sent, or null if it looks good
	$problem = match (true)
	{
		$password_hash === ''
			=> 'Making new lil&#180; URLs is switched off here',
		!lilURL::password_is_right(filter_input(INPUT_POST, 'password'), $password_hash)
			=> 'Wrong password',
		$longurl === ''
			=> 'Invalid URL',
		strlen($longurl) < 30 || strlen($longurl) > 219
			=> 'You call that a URL???',
		strlen($manual_id) > 24
			=> 'ids are meant to be short!',
		$manual_id !== '' && !lilURL::is_valid_id($manual_id)
			=> 'ids can only have letters and numbers',
		!lilURL::url_is_allowed($longurl, $allowed_strings)
			=> 'Sorry!  URLs only work for specific cases, such as '.h($allowed_strings[0]),
		!lilURL::protocol_is_allowed($longurl, $allowed_protocols)
			=> 'Invalid protocol!',
		default
			=> null,
	};

	if ( $problem !== null )
	{
		$msg = message('error', $problem);
	}
	// Looks good above!  Add the url to the database
	elseif ( $lilurl->add_url($longurl, $manual_id, $note) )
	{
		$id = $lilurl->get_id($longurl);

		$url = 'https://'.$_SERVER['SERVER_NAME'].(
			REWRITE
				? rtrim(dirname($self), '/').'/'.$id // mod_rewrite style link
				: $self.'?id='.$id                   // regular GET style link
		);

		// if add_url left a $note, it was a non-critical error.  pass it on.
		if ( $note )
		{
			$msg = message('error', h($note));
		}

		$msg .= message('success', 'Your lil&#180; URL is: <a href="'.h($url).'">'.h($url).'</a>');
	}
	else
	{
		$msg = message('error', 'Creation of your lil&#180; URL failed for some reason.');
	}
}
else // if the form hasn't been submitted, look for an id to redirect to
{
	// check GET first, then POST, then the address itself if we're using mod_rewrite
	$id = filter_input(INPUT_GET, 'id')
		?? filter_input(INPUT_POST, 'id')
		?? (REWRITE ? lilURL::id_from_uri($_SERVER['REQUEST_URI']) : '');

	// an id sent as id[]=x arrives as something other than a string
	$id = is_string($id) ? trim($id) : '';

	// if the id isn't empty and it's not this file, redirect to its url
	if ( $id !== '' && $id !== basename($self) )
	{
		// an id with anything but letters and digits can't be in the database
		$location = lilURL::is_valid_id($id) ? $lilurl->get_url($id) : lilURL::NOT_FOUND;

		if ( $location !== lilURL::NOT_FOUND )
		{
			header('Location: '.$location);
			exit;
		}

		$msg = message('error', 'Sorry, but that lil&#180; URL isn\'t in our database.');
	}
}

// after all that, look up the next default id
$next_id = $lilurl->get_next_id();

// print the form

?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
     "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">

<html>
	<head>
		<title><?php echo PAGE_TITLE; ?></title>
		
		<style type="text/css">
		body {
			font: .8em "Trebuchet MS", Verdana, Arial, Sans-Serif;
			text-align: center;
			color: #333;
			background-color: #fff;
			margin-top: 5em;
		}
		
		h1 {
			font-size: 2em;
			padding: 0;
			margin: 0;
		}

		h4 {
			font-size: 1em;
			font-weight: bold;
		}
		
		form {
			width: 28em;
			background-color: #eee;
			border: 1px solid #ccc;
			margin-left: auto;
			margin-right: auto;
			padding: 1em;
		}

		fieldset {
			border: 0;
			margin: 0;
			padding: 0.5em;
		}
		
		a {
			color: #09c;
			text-decoration: none;
			font-weight: bold;
		}

		a:visited {
			color: #07a;
		}

		a:hover {
			color: #c30;
		}

		.error, .success {
			font-size: 1.2em;
			font-weight: bold;
		}
		
		.error {
			color: #ff0000;
		}
		
		.success {
			color: #000;
		}
		
		</style>

	</head>
	
	<body>
		
		<h1><?php echo PAGE_TITLE; ?></h1>
		
		<?php echo $msg; ?>
		
<?php if ( $password_hash !== '' ): ?>
		<form action="<?php echo h($self); ?>" method="post">
			<fieldset>
				<label for="longurl">Enter a long URL:</label>
				<input type="text" name="longurl" id="longurl" autofocus="autofocus" />
			</fieldset>
			<fieldset>
				<label for="manual_id">Desired short id:</label>
				<input type="text" name="manual_id" id="manual_id" /> next: <?php echo h($next_id); ?>
			</fieldset>
			<fieldset>
				<label for="password">Password:</label>
				<input type="password" name="password" id="password" autocomplete="current-password" />
			</fieldset>
			<fieldset>
				<input type="submit" name="submit" id="submit" value="Make it lil&#180;!" />
			</fieldset>
		</form>&nbsp;
<?php endif; ?>

		<form action="<?php echo h($self); ?>" method="post">
			<fieldset>
				<label for="id">Or enter an id:</label>
				<input type="text" name="id" id="id" />
				<input type="submit" name="submit" id="submit" value="Find its URL!" />
			</fieldset>
		</form>
		<h4>Powered by a <a href="https://github.com/thunderrabbit/lilurl/">modified</a> version of <a href="http://lilurl.sourceforge.net">lilURL</a></h4>
	</body>
</html>
