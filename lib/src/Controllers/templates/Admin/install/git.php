<?php

use \Tsugi\Util\U;
use \Tsugi\Util\Git;
use \Tsugi\Util\Net;
use \Tsugi\Util\LTI;
use \Tsugi\Core\LTIX;
use \Tsugi\Core\Cache;

if ( ! \Tsugi\Services\Admin\AdminService::isAdmin() ) {
    die_with_error_log('Must be admin to run git commands');
}

$retval = array();


if ( isset($_SESSION['git_results']) ) {
    echo("<p>Results of command:</p>\n");
    echo("<pre>\n");
    echo(htmlentities($_SESSION['git_results']));
    echo("\n</pre>\n");
    unset($_SESSION['git_results']);
    return;
}

$available = array();
$installed = array();
$paths = array();

// In case we need a setuid copy of git
if ( isset($CFG->git_command) && is_string($CFG->git_command) ) {
    Git::set_bin($CFG->git_command);
}

// Figure out the git version
try {
    $repo = new \Tsugi\Util\GitRepo($CFG->dirroot);
    $git_version = $repo->run('--version');
} catch (Exception $e) {
    $error = 'Caught exception: '.$e->getMessage(). "\n";
    die_with_error_log('Unable to execute git. '.$error);
}

if ( !isset($_REQUEST['command']) ) {
    die_with_error_log('command option required');
}

// Get database connection
$PDOX = LTIX::getConnection();

// Check to see if we are in a cluster
$other_nodes = count(\Tsugi\Services\Admin\AdminService::getClusterIPs());

// Get all the paths including tsugi
$tsugihash = md5($CFG->dirroot);
$paths = array();
$paths[$tsugihash] = $CFG->dirroot;
if ( isset($CFG->install_folder) ) {
    $path = U::remove_relative_path($CFG->install_folder);
    $folders = \Tsugi\Services\Admin\AdminService::findAllFolders($path);
    foreach($folders as $folder){
        $git = $folder . '/.git';
        if ( !is_dir($git) ) continue;
        $paths[md5($folder)] = $folder;
    }
}

// Handle the log request
$command = $_REQUEST['command'];
if ( $command == 'log' ) {
    if ( ! isset($_REQUEST['path'])) {
        die_with_error_log('log command requires path parameter');
    }
    if ( ! isset($paths[$_REQUEST['path']]) ) {
        die_with_error_log('Unknown path');
    }
    $path = $paths[$_REQUEST['path']];

    try {
        $repo = new \Tsugi\Util\GitRepo($path);
        $origin = \Tsugi\Services\Admin\AdminService::getRepoOrigin($repo);
        $log = $repo->run('log -20');
        echo("<p>First 20 log entries below. For more information visit the repository at\n");
        echo('<a href="'.htmlentities($origin).'" target="_blank">'.htmlentities($origin)."</a>\n");
        echo("</p>\n");
        echo("<pre>\n");
        echo(htmlentities($log));
        echo("\n</pre>\n");
    } catch (Exception $e) {
        $error = 'Caught exception: '.$e->getMessage(). "\n";
        die_with_error_log('Unable to execute git. '.$error);
    }
    return;
}

// Do sanity checking on all requests
$remote = false;
$sub_folder = false;
$repo = false;
$origin = false;
$log = false;
if ( $command == 'pull' ) {
    if ( ! isset($_REQUEST['path'])) {
        die_with_error_log('pull command requires path parameter');
    }
    if ( ! isset($paths[$_REQUEST['path']]) ) {
        die_with_error_log('Unknown path');
    }

    $path = $paths[$_REQUEST['path']];

    try {
        $repo = new \Tsugi\Util\GitRepo($path);
        $origin = \Tsugi\Services\Admin\AdminService::getRepoOrigin($repo);
    } catch (Exception $e) {
        $error = 'Caught exception: '.$e->getMessage(). "\n";
        die_with_error_log('Unable to execute git. '.$error);
    }
} else if ( $command == 'clone' ) {
    if ( ! isset($CFG->install_folder) ) {
        die_with_error_log('Install folder is not configured');
    }

    if ( ! isset($_REQUEST['remote'])) {
        die_with_error_log('clone command requires remote parameter');
    }
    // TODO: Demand no special characters
    $remote = $_REQUEST['remote'];
    if (! U::conservativeUrl($remote) ) {
        die_with_error_log('Badly formatted git URL: '.$remote);
    }
    if ( isset($_REQUEST['folder']) ) {
        $sub_folder = $_REQUEST['folder'];
        if ( strlen($sub_folder) < 1 || ! U::goodFolder($sub_folder) ) {
            die_with_error_log('Bad folder name: '.$sub_folder);
        }
    }
} else {
    die_with_error_log('Unknown git command');
}

// Handle the pull POST - do the actual work
if ( isset($_POST['command']) ) {
    if ( \Tsugi\Controllers\Tool::csrfRedirect(addSession('git.php')) ) return;
}

if ( isset($_POST['command']) && $command == "pull" ) {
    $path = $paths[$_REQUEST['path']];

    try {
        $repo = new \Tsugi\Util\GitRepo($path);
        $origin = \Tsugi\Services\Admin\AdminService::getRepoOrigin($repo);
        $log = $repo->run('pull');
        $results = "Repository: $origin \n";
        $results .= "Command: git pull\n\n";
        $results .= $log;
        $_SESSION['git_results'] = $results;
        header('Location: '.addSession('git.php'));
        return;
    } catch (Exception $e) {
        $error = 'Caught exception: '.$e->getMessage(). "\n";
        die_with_error_log('Unable to execute git. '.$error);
    }
}
// Handle the clone request in a cluster
if ( $other_nodes >= 1 && isset($_POST['command']) && $command == "clone" ) {
    $folder = $CFG->install_folder.'/'.basename($remote,'.git');
    $folder = \Tsugi\Util\U::remove_relative_path($folder);
    $sql = "INSERT INTO {$CFG->dbprefix}lms_tools
        ( toolpath, name, description, clone_url, gitversion, created_at, updated_at ) VALUES
        ( :toolpath, :name, :description, :clone_url, :gitversion, NOW(), NULL )";
    $values = array(
        ":toolpath" => $folder,
        ":name" => 'name',
        ":description" => 'description',
        ":clone_url" => $remote,
        ":gitversion" => 'main'
    );
    $q = $PDOX->queryReturnError($sql, $values);
    $_SESSION['git_results'] = "Tool scheduled for cluster-wide installation";
    header('Location: '.addSession('git.php'));
    return;
}

// Handle the clone POST - do the actual work
if ( $other_nodes < 1 && isset($_POST['command']) && $command == "clone" ) {

    try {
        $folder = $CFG->install_folder.'/'.basename($remote,'.git');
        $folder = \Tsugi\Util\U::remove_relative_path($folder);
        $repo = new \Tsugi\Util\GitRepo($folder, true,  false);
        $log = $repo->clone_from($remote);
        $results = "Command: git clone $remote\n";
        $results .= "Folder: $folder\n\n";
        $results .= $log;

        // Read the files...
        $files = scandir($folder);
        if ( count($files) < 2 ) {
            $results .= "No Files Checked Out\n";
        } else {
            $results .= "Checked Out:\n";
            foreach($files as $file) {
                if ( $file == '.' || $files == '..' ) continue;
                $results .= '  '.$file."\n";
            }
            $detail = new \stdClass();
            \Tsugi\Services\Admin\AdminService::addRepoInfo($detail, $repo);
            if ( isset($detail->status) ) {
                $results .= "\nStatus:\n";
                $results .= $detail->status;
            }

            $sql = "INSERT INTO {$CFG->dbprefix}lms_tools
                ( toolpath, name, description, clone_url, gitversion, created_at, updated_at ) VALUES
                ( :toolpath, :name, :description, :clone_url, :gitversion, NOW(), NOW() )";
            $values = array(
                ":toolpath" => $folder,
                ":name" => 'name',
                ":description" => 'description',
                ":clone_url" => $remote,
                ":gitversion" => \Tsugi\Services\Admin\AdminService::getRepoDefaultBranch($repo)
            );
            $q = $PDOX->queryReturnError($sql, $values);

            // Update the status for this cluster
            \Tsugi\Services\Admin\AdminService::updateToolStatus($folder, $detail);
        }


        $_SESSION['git_results'] = $results;
        header('Location: '.addSession('git.php'));
        return;
    } catch (Exception $e) {
        $error = 'Caught exception: '.$e->getMessage(). "\n";
        die_with_error_log('Unable to execute git. '.$error);
    }
}

// Fall through, set up form and POST
$OUTPUT->header();
$OUTPUT->bodyStart();
$OUTPUT->flashMessages();

if ( $command == 'pull' ) {
?>
<form method="POST">
<?= \Tsugi\Controllers\Tool::csrfField() ?>
<p>
Git Command: <?= htmlentities($command) ?>
</p><p>
Git Repository: <?= htmlentities($origin) ?>
</p><p>
<input type="hidden" name="command" value="<?= htmlentities($command) ?>">
<input type="hidden" name="path" value="<?= htmlentities($_REQUEST['path']) ?>">
<input type="submit" value="execute">
</form>
<?php
} else if ( $command == 'clone' ) {
?>
<form method="POST">
<?= \Tsugi\Controllers\Tool::csrfField() ?>
<p>
Git Command: <?= htmlentities($command) ?>
</p><p>
Git Repository: <?= htmlentities($_REQUEST['remote']) ?>
</p><p>
<input type="hidden" name="command" value="<?= htmlentities($command) ?>">
<input type="hidden" name="remote" value="<?= htmlentities($_REQUEST['remote']) ?>">
<input type="submit" value="execute">
</form>
<?php
} else {
    die_with_error_log('Unknown git command');
}

$OUTPUT->bodyStart();
