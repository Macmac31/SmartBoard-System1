<?php
$f = __DIR__.'/ai-key.local.php';
define('AI_API_KEY', is_file($f) ? require $f : '');
const AI_MODEL='gemini-3.8-flash';   // if 503 keeps happening, try 'gemini-flash-latest'