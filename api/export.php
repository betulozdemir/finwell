<?php
// Vercel entry point: runs the page from the project root (see vercel.json routes).
chdir(__DIR__ . '/..');
require __DIR__ . '/../export.php';
