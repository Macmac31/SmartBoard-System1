<?php
$f = __DIR__.'/ai-key.local.php';
define('AI_API_KEY', is_file($f) ? require $f : '');
const AI_MODEL='llama3.2';