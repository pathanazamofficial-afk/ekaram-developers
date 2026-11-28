<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$destination = $argv[1] ?? __DIR__ . '/../data/plots.csv';
if (file_exists($destination)) {
    fwrite(STDERR, "Destination already exists; choose a different file.\n");
    exit(1);
}

$statement = Database::connection()->prepare(
    "SELECT pl.plot_number FROM plots pl JOIN projects p ON p.id = pl.project_id
     WHERE p.name LIKE :name ORDER BY CAST(pl.plot_number AS UNSIGNED), pl.plot_number"
);
$statement->execute(['name' => '%Quantum City%']);
$numbers = $statement->fetchAll(PDO::FETCH_COLUMN);
if (count($numbers) !== 235 || count(array_unique($numbers)) !== 235) {
    fwrite(STDERR, "Expected exactly 235 unique Quantum City plot numbers.\n");
    exit(1);
}

$file = fopen($destination, 'x');
if ($file === false) {
    throw new RuntimeException('Unable to create plot number CSV.');
}
fputcsv($file, ['plot_number'], ',', '"', '');
foreach ($numbers as $number) {
    fputcsv($file, [$number], ',', '"', '');
}
fclose($file);
echo "Exported 235 existing plot numbers.\n";
