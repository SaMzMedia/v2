<?php
declare(strict_types=1);
/**
 * MCCodes v2 by Dabomstew & ColdBlooded
 * 
 * Repository: https://github.com/davemacaulay/mccodesv2
 * License: MIT License
 */

global $db, $set;
require_once('globals_nonauth.php');
// Check CSRF input
if (!isset($_POST['verf'])
        || !verify_csrf_code('login', stripslashes($_POST['verf'])))
{
    die(
            "<h3>{$set['game_name']} Error</h3>
Your request has expired for security reasons! Please try again.<br />
<a href='login.php'>&gt; Back</a>");
}
// Check username and password input
$username =
        (array_key_exists('username', $_POST) && is_string($_POST['username']))
                ? $_POST['username'] : '';
$password =
        (array_key_exists('password', $_POST) && is_string($_POST['password']))
                ? $_POST['password'] : '';
if (empty($username) || empty($password))
{
    die(
            "<h3>{$set['game_name']} Error</h3>
	You did not fill in the login form!<br />
	<a href='login.php'>&gt; Back</a>");
}
$form_username = $db->escape(stripslashes($username));
$raw_password = stripslashes($password);
$uq =
        $db->query(
                "SELECT `userid`, `userpass`, `pass_salt`
                 FROM `users`
                 WHERE `login_name` = '$form_username'");
if ($db->num_rows($uq) == 0)
{
    $db->free_result($uq);
    die(
            "<h3>{$set['game_name']} Error</h3>
	Invalid username or password!<br />
	<a href='login.php'>&gt; Back</a>");
}
else
{
    $mem = $db->fetch_row($uq);
    $db->free_result($uq);
    $login_failed = false;
    // Legacy no-salt MD5: auto-upgrade to bcrypt on successful login
    if (empty($mem['pass_salt']) && password_get_info($mem['userpass'])['algo'] === 0)
    {
        if (md5($raw_password) != $mem['userpass'])
        {
            $login_failed = true;
        }
        else
        {
            // Upgrade the stored password from plain MD5 to bcrypt
            $new_hash = password_hash($raw_password, PASSWORD_BCRYPT);
            $e_hash = $db->escape($new_hash);
            $db->query(
                    "UPDATE `users`
            		 SET `pass_salt` = '', `userpass` = '$e_hash'
            		 WHERE `userid` = {$mem['userid']}");
        }
    }
    else
    {
        $login_failed =
                !(verify_user_password($raw_password, $mem['pass_salt'],
                        $mem['userpass']));
        // Auto-upgrade legacy salted MD5 passwords to bcrypt on successful login
        if (!$login_failed && password_get_info($mem['userpass'])['algo'] === 0)
        {
            $new_hash = password_hash($raw_password, PASSWORD_BCRYPT);
            $e_hash = $db->escape($new_hash);
            $db->query(
                    "UPDATE `users`
                     SET `pass_salt` = '', `userpass` = '$e_hash'
                     WHERE `userid` = {$mem['userid']}");
        }
    }
    if ($login_failed)
    {
        die(
                "<h3>{$set['game_name']} Error</h3>
		Invalid username or password!<br />
		<a href='login.php'>&gt; Back</a>");
    }
    session_regenerate_id();
    $_SESSION['loggedin'] = 1;
    $_SESSION['userid'] = $mem['userid'];
    $IP = $db->escape($_SERVER['REMOTE_ADDR']);
    $db->query(
            "UPDATE `users`
             SET `lastip_login` = '$IP', `last_login` = "
                    . $_SERVER['REQUEST_TIME']
                    . "
             WHERE `userid` = {$mem['userid']}");
    if ($set['validate_period'] == 'login' && $set['validate_on'])
    {
        $db->query(
                "UPDATE `users`
                 SET `verified` = 0
                 WHERE `userid` = {$mem['userid']}");
    }
    $loggedin_url = 'https://' . determine_game_urlbase() . '/loggedin.php';
    header("Location: {$loggedin_url}");
    exit;
}
