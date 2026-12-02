<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app.php';
require_once __DIR__ . '/random_forest_features.php';

$database = campus_db();
$imageItems = $database->query(
    "SELECT * FROM items WHERE id IN (1, 2, 3, 4, 5, 7, 8, 9, 10, 11, 12, 13)"
)->fetchAll();

$imageEmbeddings = campus_ml_image_embeddings($imageItems);

echo "Image embeddings generated: "
    . count($imageEmbeddings)
    . PHP_EOL . PHP_EOL;
$pairs = [
    [1, 2],
    [3, 4],
    [5, 7],
    [8, 9],
    [11, 10],
    [13, 12],
];

foreach ($pairs as [$lostId, $foundId]) {
    $statement = $database->prepare(
        "SELECT * FROM items WHERE id IN (?, ?)"
    );

    $statement->execute([$lostId, $foundId]);
    $items = $statement->fetchAll();

    $lost = null;
    $found = null;

    foreach ($items as $item) {
        if ($item['item_type'] === 'lost') {
            $lost = $item;
        } elseif ($item['item_type'] === 'found') {
            $found = $item;
        }
    }

    if ($lost === null || $found === null) {
        echo "Pair {$lostId}/{$foundId}: Reports not found.\n\n";
        continue;
    }

    echo "Extracting features for pair {$lostId}/{$foundId}...\n";
    flush();
    $features = campus_rf_extract_features(
    $lost,
    $found,
    $imageEmbeddings
);

    echo "Pair {$lostId}/{$foundId}\n";
    echo json_encode(
        $features,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    );
    echo "\n\n";
}
