<?php
declare(strict_types=1);
/**
 * MCCodes v2 by Dabomstew & ColdBlooded
 *
 * Repository: https://github.com/davemacaulay/mccodesv2
 * License: MIT License
 */

global $ir, $h;
require_once('sglobals.php');
if (!check_access('manage_forums')) {
    echo 'You cannot access this area.
    <br />&gt; <a href="index.php">Go Home</a>';
    $h->endpage();
    exit;
}
if (!isset($_GET['action']))
{
    $_GET['action'] = '';
}
switch ($_GET['action'])
{
case 'addforum':
    addforum();
    break;
case 'editforum':
    editforum();
    break;
case 'delforum':
    delforum();
    break;
default:
    echo 'Error: This script requires an action.';
    break;
}

/**
 * @return void
 */
function addforum(): void
{
    global $db, $h;
    $name =
            (isset($_POST['name'])
                    && preg_match(
                            "/^[a-z0-9_]+([\\s]{1}[a-z0-9_]|[a-z0-9_])+$/i",
                            $_POST['name']))
                    ? strip_tags(stripslashes($_POST['name']))
                    : '';
    $desc =
            (isset($_POST['desc']))
                    ? strip_tags(stripslashes($_POST['desc']))
                    : '';
    $auth =
            (isset($_POST['auth'])
                    && in_array($_POST['auth'], ['staff', 'public'], true))
                    ? $_POST['auth'] : 'public';
    if ($auth && $desc && $name)
    {
        staff_csrf_stdverify('staff_addforum',
                'staff_forums.php?action=addforum');
        $chk_stmt = $db->prepare(
                        "SELECT COUNT(`ff_id`)
                         FROM `forum_forums`
                         WHERE `ff_name` = ?");
        $chk_stmt->bind_param("s", $name);
        $chk_stmt->execute();
        $q = $chk_stmt->get_result();
        if ($db->fetch_single($q))
        {
            $db->free_result($q);
            echo 'Forum name already exists, please try another.<br />
            &gt; <a href="staff_forums.php?action=addforum">Go back</a>';
            $h->endpage();
            exit;
        }
        $db->free_result($q);
        $ins_stmt = $db->prepare(
                "INSERT INTO `forum_forums`
                 (`ff_name`, `ff_desc`, `ff_auth`, `ff_lp_poster_name`,
                 `ff_lp_t_name`)
                 VALUES(?, ?, ?, 'N/A', 'N/A')");
        $ins_stmt->bind_param("sss", $name, $desc, $auth);
        $ins_stmt->execute();
        echo 'Forum ' . $name
                . ' added to the game.<br />&gt; <a href="staff.php">Goto Main</a>';
        stafflog_add('Created ' . $auth . ' Forum ' . $name);
    }
    else
    {
        $csrf = request_csrf_html('staff_addforum');
        echo "
        <h3>Add Forum</h3>
        <hr />
        <form action='staff_forums.php?action=addforum' method='post'>
        	Name: <input type='text' name='name' />
        <br />
        	Description: <input type='text' name='desc' />
        <br />
        	Authorization:
        		<input type='radio' name='auth' value='public' checked='checked' /> Public
        		<input type='radio' name='auth' value='staff' /> Staff Only
        <br />
        	{$csrf}
        	<input type='submit' value='Add Forum' />
        </form>
            ";
    }
}

/**
 * @return void
 */
function edit_forum_select(): void
{
    $csrf = request_csrf_html('staff_editforum1');
    echo "
        <h3>Editing a Forum</h3><hr />
        <form action='staff_forums.php?action=editforum' method='post'>
        	<input type='hidden' name='step' value='1' />
        	Forum: " . forum2_dropdown('id')
        . "<br />
            {$csrf}
        	<input type='submit' value='Edit Forum' />
        </form>
           ";
}

/**
 * @return void
 */
function edit_forum_configure(): void
{
    global $db, $h;
    $_POST['id'] =
        (isset($_POST['id']) && is_numeric($_POST['id']))
            ? abs(intval($_POST['id'])) : '';
    if (empty($_POST['id']))
    {
        echo 'Invalid input.<br />
            &gt; <a href="staff_forums.php?action=editforum">Go back</a>';
        $h->endpage();
        exit;
    }
    staff_csrf_stdverify('staff_editforum1',
        'staff_forums.php?action=editforum');
    $stmt = $db->prepare(
            "SELECT `ff_auth`, `ff_name`, `ff_desc`
                         FROM `forum_forums`
                         WHERE `ff_id` = ?");
    $stmt->bind_param("i", $_POST['id']);
    $stmt->execute();
    $q = $stmt->get_result();
    if ($db->num_rows($q) == 0)
    {
        $db->free_result($q);
        echo 'Forum id doesn\'t exist.<br />
            &gt; <a href="staff_forums.php?action=editforum">Go back</a>';
        $h->endpage();
        exit;
    }
    $old = $db->fetch_row($q);
    $db->free_result($q);
    $check_p = ($old['ff_auth'] == 'public') ? 'checked' : '';
    $check_s = ($old['ff_auth'] == 'staff') ? 'checked' : '';
    $csrf = request_csrf_html('staff_editforum2');
    echo '
        <h3>Editing a Forum</h3><hr />
        <form action="staff_forums.php?action=editforum" method="post">
        	<input type="hidden" name="step" value="2" />
        	<input type="hidden" name="id" value="' . $_POST['id']
        . '" />
        	Name: <input type="text" name="name" value="' . $old['ff_name']
        . '" />
        <br />
        	Description: <input type="text" name="desc" value="'
        . $old['ff_desc']
        . '" />
        <br />
        Authorization: <input type="radio" name="auth" value="public" '
        . $check_p
        . ' /> Public <input type="radio" name="auth" value="staff" '
        . $check_s . ' /> Staff
        <br />
        	' . $csrf
        . '
        	<input type="submit" value="Edit Forum" />
        </form>
           ';
}

/**
 * @return void
 */
function edit_forum_do(): void
{
    global $db, $h;
    $name =
        (isset($_POST['name'])
            && preg_match(
                "/^[a-z0-9_]+([\\s]{1}[a-z0-9_]|[a-z0-9_])+$/i",
                $_POST['name']))
            ? strip_tags(stripslashes($_POST['name']))
            : '';
    $desc =
        (isset($_POST['desc']))
            ? strip_tags(stripslashes($_POST['desc']))
            : '';
    $auth =
        (isset($_POST['auth'])
            && in_array($_POST['auth'], ['staff', 'public']))
            ? $_POST['auth'] : 'public';
    $_POST['id'] =
        (isset($_POST['id']) && is_numeric($_POST['id']))
            ? abs(intval($_POST['id'])) : '';
    if (empty($_POST['id']) || empty($name) || empty($desc))
    {
        echo 'Invalid input.<br />
            &gt; <a href="staff_forums.php?action=editforum">Go back</a>';
        $h->endpage();
        exit;
    }
    staff_csrf_stdverify('staff_editforum2',
        'staff_forums.php?action=editforum');
    $chk2_stmt = $db->prepare(
            "SELECT COUNT(`ff_id`)
                         FROM `forum_forums`
                         WHERE `ff_name` = ?
                         AND `ff_id` != ?");
    $chk2_stmt->bind_param("si", $name, $_POST['id']);
    $chk2_stmt->execute();
    $q = $chk2_stmt->get_result();
    if ($db->fetch_single($q) > 0)
    {
        $db->free_result($q);
        echo 'Forum name already exists.<br />
            &gt; <a href="staff_forums.php?action=editforum">Go back</a>';
        $h->endpage();
        exit;
    }
    $db->free_result($q);
    $chk3_stmt = $db->prepare(
            "SELECT COUNT(`ff_id`)
                         FROM `forum_forums`
                         WHERE `ff_id` = ?");
    $chk3_stmt->bind_param("i", $_POST['id']);
    $chk3_stmt->execute();
    $q = $chk3_stmt->get_result();
    if ($db->fetch_single($q) == 0)
    {
        $db->free_result($q);
        echo 'Forum id doesn\'t exist.<br />
            &gt; <a href="staff_forums.php?action=editforum">Go back</a>';
        $h->endpage();
        exit;
    }
    $db->free_result($q);
    $upd_stmt = $db->prepare(
            "UPDATE `forum_forums`
                 SET `ff_desc` = ?, `ff_name` = ?,
                 `ff_auth` = ?
                 WHERE `ff_id` = ?");
    $upd_stmt->bind_param("sssi", $desc, $name, $auth, $_POST['id']);
    $upd_stmt->execute();
    echo 'Forum ' . $name
        . ' was edited successfully.<br />
                &gt; <a href="staff.php">Goto Main</a>';
    stafflog_add("Edited forum $name");
}
/**
 * @return void
 */
function editforum(): void
{
    global $db, $h;
    if (!isset($_POST['step']))
    {
        $_POST['step'] = '0';
    }
    switch ($_POST['step'])
    {
    case '2':
        edit_forum_do();
        break;
    case '1':
        edit_forum_configure();
        break;
    default:
        edit_forum_select();
        break;
    }
}

/**
 * @return void
 */
function delforum(): void
{
    global $db, $h;
    $_POST['forum'] =
            (isset($_POST['forum']) && is_numeric($_POST['forum']))
                    ? abs(intval($_POST['forum'])) : '';
    $_POST['forum2'] =
            (isset($_POST['forum2']) && is_numeric($_POST['forum2']))
                    ? abs(intval($_POST['forum2'])) : '';
    if ($_POST['forum'] && $_POST['forum2'])
    {
        staff_csrf_stdverify('staff_delforum',
                'staff_forums.php?action=delforum');
        if ($_POST['forum'] == $_POST['forum2'])
        {
            echo 'Fields are the same.<br />
            &gt; <a href="staff_forums.php?action=delforum">Go back</a>';
            $h->endpage();
            exit;
        }
        $cnt_stmt = $db->prepare(
                        "SELECT COUNT(`ff_id`)
                         FROM `forum_forums`
                         WHERE `ff_id` IN(?, ?)");
        $cnt_stmt->bind_param("ii", $_POST['forum'], $_POST['forum2']);
        $cnt_stmt->execute();
        $q = $cnt_stmt->get_result();
        if ($db->fetch_single($q) < 2)
        {
            $db->free_result($q);
            echo 'One of the two forums selected doesn\'t exist.<br />
            &gt; <a href="staff_forums.php?action=delforum">Go back</a>';
            $h->endpage();
            exit;
        }
        $db->free_result($q);
        $upd_posts_stmt = $db->prepare(
                "UPDATE `forum_posts`
                 SET `fp_forum_id` = ?
                 WHERE `fp_forum_id` = ?");
        $upd_posts_stmt->bind_param("ii", $_POST['forum2'], $_POST['forum']);
        $upd_posts_stmt->execute();
        $upd_topics_stmt = $db->prepare(
                "UPDATE `forum_topics`
                 SET `ft_forum_id` = ?
                 WHERE `ft_forum_id` = ?");
        $upd_topics_stmt->bind_param("ii", $_POST['forum2'], $_POST['forum']);
        $upd_topics_stmt->execute();
        recache_forum($_POST['forum2']);
        $fname_stmt = $db->prepare(
                        "SELECT `ff_name`
                         FROM `forum_forums`
                         WHERE `ff_id` = ?");
        $fname_stmt->bind_param("i", $_POST['forum']);
        $fname_stmt->execute();
        $q = $fname_stmt->get_result();
        $old = $db->fetch_single($q);
        $db->free_result($q);
        $del_f_stmt = $db->prepare(
                "DELETE FROM `forum_forums`
                 WHERE `ff_id` = ?");
        $del_f_stmt->bind_param("i", $_POST['forum']);
        $del_f_stmt->execute();
        echo 'Forum ' . $old
                . ' deleted.<br />
        &gt; <a href="staff.php">Goto Main</a>';
        stafflog_add("Deleted forum {$old}");
    }
    else
    {
        $csrf = request_csrf_html('staff_delforum');
        echo "
        <script type='text/javascript'>
        function checkme()
        {
        	if(document.theform.forum.value == document.theform.forum2.value)
        	{
        		alert('You cannot select the same forum to move the posts to.');
        		return false;
        	}
        	return true;
        }
        </script>
        <h3>Delete Forum</h3>
        <hr />
        Deleting a forum is permanent - be sure.
        <form action='staff_forums.php?action=delforum' method='post' name='theform' onsubmit='return checkme();'>
        	Forum: " . forum2_dropdown()
                . '
        <br />
        	Move posts &amp; topics in the deleted forum to: '
                . forum2_dropdown('forum2')
                . "
        <br />
        	{$csrf}
        	<input type='submit' value='Delete Forum' />
        </form>";
    }
}

/**
 * @param $forum
 * @return void
 */
function recache_forum($forum): void
{
    global $db;
    $forum = abs((int) $forum);
    if ($forum <= 0)
    {
        return;
    }
    echo "Recaching forum ID $forum ... ";
    $rc_stmt = $db->prepare(
                    "SELECT `fp_poster_name`, `fp_time`, `fp_poster_id`,
                     `ft_name`, `ft_id`
                     FROM `forum_posts` AS `p`
                     LEFT JOIN `forum_topics` AS `t`
                     ON `p`.`fp_topic_id` = `t`.`ft_id`
                     WHERE `p`.`fp_forum_id` = ?
                     ORDER BY `p`.`fp_time` DESC
                     LIMIT 1");
    $rc_stmt->bind_param("i", $forum);
    $rc_stmt->execute();
    $q = $rc_stmt->get_result();
    if ($db->num_rows($q) == 0)
    {
        $db->free_result($q);
        $upd_empty_stmt = $db->prepare(
                "UPDATE `forum_forums`
                 SET `ff_lp_time` = 0, `ff_lp_poster_id` = 0,
                 `ff_lp_poster_name` = 'N/A', `ff_lp_t_id` = 0,
                 `ff_lp_t_name` = 'N/A', `ff_posts` = 0, `ff_topics` = 0
                  WHERE `ff_id` = ?");
        $upd_empty_stmt->bind_param("i", $forum);
        $upd_empty_stmt->execute();
    }
    else
    {
        $r = $db->fetch_row($q);
        $db->free_result($q);
        $posts_stmt = $db->prepare(
                        "SELECT COUNT(`fp_id`)
        				   FROM `forum_posts`
        				   WHERE `fp_forum_id` = ?");
        $posts_stmt->bind_param("i", $forum);
        $posts_stmt->execute();
        $posts_q = $posts_stmt->get_result();
        $posts = $db->fetch_single($posts_q);
        $db->free_result($posts_q);
        $topics_stmt = $db->prepare(
                        "SELECT COUNT(`ft_id`)
        				   FROM `forum_topics`
        				   WHERE `ft_forum_id` = ?");
        $topics_stmt->bind_param("i", $forum);
        $topics_stmt->execute();
        $topics_q = $topics_stmt->get_result();
        $topics = $db->fetch_single($topics_q);
        $db->free_result($topics_q);
        $upd_f_stmt = $db->prepare(
                "UPDATE `forum_forums`
                 SET `ff_lp_time` = ?,
                 `ff_lp_poster_id` = ?,
                 `ff_lp_poster_name` = ?, `ff_lp_t_id` = ?,
                 `ff_lp_t_name` = ?, `ff_posts` = ?,
                 `ff_topics` = ?
                 WHERE `ff_id` = ?");
        $upd_f_stmt->bind_param("iisisiii", $r['fp_time'], $r['fp_poster_id'],
                $r['fp_poster_name'], $r['ft_id'], $r['ft_name'],
                $posts, $topics, $forum);
        $upd_f_stmt->execute();
    }
    echo ' ... Done<br />';
}
$h->endpage();
