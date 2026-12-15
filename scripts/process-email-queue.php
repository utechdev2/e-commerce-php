<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found.\n"); }
$services=require dirname(__DIR__).'/app/bootstrap.php';
$queue=new App\Core\EmailNotificationQueue(($services['database'])(),$services['config']);
$sent=$queue->processDue(25);
echo sprintf("Email queue run complete. %d notification(s) sent successfully.\n",$sent);
