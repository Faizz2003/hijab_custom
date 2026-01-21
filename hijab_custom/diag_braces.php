<?php
$lines = file(__DIR__ . '/checkout.php');
$count = 0;
foreach ($lines as $i => $line) {
    if ($i > 220) break;
    $open = substr_count($line, '{');
    $close = substr_count($line, '}');
    $count += $open - $close;
    echo str_pad($i+1, 4, ' ', STR_PAD_LEFT) . " open=$open close=$close cum=$count \t" . rtrim($line) . "\n";
}
echo "FINAL CUMULATIVE: $count\n";
