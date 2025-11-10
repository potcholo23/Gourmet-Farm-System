<?php
session_start();

if (isset($_POST['conversation']) && isset($_SESSION['UserLogin'])) {
    $_SESSION['assistant_conversation'] = json_decode($_POST['conversation'], true);
    echo 'OK';
} else {
    echo 'Error';
}
?>