<?php
// errors.php - Global error and exception logger for 9sty & JB

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

define('DEBUG_LOG_FILE', __DIR__ . '/debug.log');

// Log custom PHP errors
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    $timestamp = date('Y-m-d H:i:s');
    $errorType = match ($errno) {
        E_USER_ERROR => 'Fatal Error',
        E_USER_WARNING => 'Warning',
        E_USER_NOTICE => 'Notice',
        E_WARNING => 'Warning',
        E_NOTICE => 'Notice',
        E_DEPRECATED => 'Deprecated',
        default => 'Error (' . $errno . ')'
    };
    
    $message = "[$timestamp] [$errorType] $errstr in $errfile on line $errline" . PHP_EOL;
    @file_put_contents(DEBUG_LOG_FILE, $message, FILE_APPEND);
    return false; // Show in browser as well (if display_errors is on)
});

// Log exceptions (e.g. database errors)
set_exception_handler(function(Throwable $exception) {
    $timestamp = date('Y-m-d H:i:s');
    $message = "[$timestamp] [Exception] " . $exception->getMessage() . " in " . $exception->getFile() . " on line " . $exception->getLine() . PHP_EOL;
    $message .= "Stack trace:" . PHP_EOL . $exception->getTraceAsString() . PHP_EOL;
    @file_put_contents(DEBUG_LOG_FILE, $message, FILE_APPEND);
    
    http_response_code(500);
    echo "<div style='direction: ltr; text-align: left; padding: 20px; background: #fee; border: 1px solid #fcc; color: #900; font-family: monospace; font-size: 14px;'>";
    echo "<h2>An unexpected error occurred / حدث خطأ غير متوقع</h2>";
    echo "<p><b>Message:</b> " . htmlspecialchars($exception->getMessage()) . "</p>";
    echo "<p><b>File:</b> " . htmlspecialchars($exception->getFile()) . " (Line: " . $exception->getLine() . ")</p>";
    echo "<p>Details have been saved to <b>debug.log</b>. Check this file for more info.</p>";
    echo "</div>";
    exit;
});
