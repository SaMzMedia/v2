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
$raw_username = stripslashes($username);
$raw_password = stripslashes($password);
$stmt = $db->prepare(
        "SELECT `userid`, `userpass`, `pass_salt`
         FROM `users`
         WHERE `login_name` = ?");
$stmt->bind_param("s", $raw_username);
$stmt->execute();
$uq = $stmt->get_result();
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
    // Pass Salt generation: autofix
    if (empty($mem['pass_salt']))
    {
        if (md5($raw_password) != $mem['userpass'])
        {
            $login_failed = true;
        }
        $salt = generate_pass_salt();
        $enc_psw = encode_password($mem['userpass'], $salt, true);
        $stmt2 = $db->prepare(
                "UPDATE `users`
                 SET `pass_salt` = ?, `userpass` = ?
                 WHERE `userid` = ?");
        $stmt2->bind_param("ssi", $salt, $enc_psw, $mem['userid']);
        $stmt2->execute();
    }
    else
    {
        $login_failed =
                !(verify_user_password($raw_password, $mem['pass_salt'],
                        $mem['userpass']));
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
    $IP = $_SERVER['REMOTE_ADDR'];
    $request_time = (int)$_SERVER['REQUEST_TIME'];
    $stmt3 = $db->prepare(
            "UPDATE `users`
             SET `lastip_login` = ?, `last_login` = ?
             WHERE `userid` = ?");
    $stmt3->bind_param("sii", $IP, $request_time, $mem['userid']);
    $stmt3->execute();
    if ($set['validate_period'] == 'login' && $set['validate_on'])
    {
        $stmt4 = $db->prepare(
                "UPDATE `users`
                 SET `verified` = 0
                 WHERE `userid` = ?");
        $stmt4->bind_param("i", $mem['userid']);
        $stmt4->execute();
    }
    $loggedin_url = 'https://' . determine_game_urlbase() . '/loggedin.php';
    header("Location: {$loggedin_url}");
    exit;
}
