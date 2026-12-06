<?php

require_once('work/module/table/table.game.php');

spl_autoload_register(function ($class) {
    $prefix = 'Bga\\Games\\keyflowerrewrite\\';
    if (str_starts_with($class, $prefix)) {
        $file = 'modules/php/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (file_exists($file)) {
            require $file;
            return true;
        }
    }
    $file = "tests/php/" . str_replace('\\', '/', $class) . '.php';
    if (file_exists($file)) {
        require $file;
        return true;
    }
    return false;
});
