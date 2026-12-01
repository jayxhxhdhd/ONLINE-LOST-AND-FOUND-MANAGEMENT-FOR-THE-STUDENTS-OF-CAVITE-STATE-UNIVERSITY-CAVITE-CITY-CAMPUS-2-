<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app.php';

$database = campus_db();

// Only use pairs whose physical identity has been verified.
$pairs = [
    [1, 2, 1],   // Backpack - Match
    [3, 4, 1],   // Rubber Shoes - Match
    [5, 7, 0],   // Adidas Shoes - Non-match
    [8, 9, 0],   // Water Bottle - Non-match
    [11, 10, 0], // Ballpen - Non-match
    [13, 12, 0], // Socks - Non-match
];

$features = [
    'title_similarity',
    'description_similarity',
    'location_similarity',
    'category_match',
    'date_difference_days',
    'image_similarity',
    'brand_match',
    'color_match',
    'size_match',
];

// Collect all unique report IDs.
$itemIds = [];

foreach ($pairs as [$lostId, $foundId, $label]) {
    $itemIds[] = $lostId;
    $itemIds[] = $foundId;
}

$itemIds = array_values(array_unique($itemIds));

// Load all reports from the database.
$placeholders = implode(',', array_fill(0, count($itemIds), '?'));

$statement = $database->prepare(
    "SELECT * FROM items WHERE id IN ($placeholders)"
);

$statement->execute($itemIds);

$itemsById = [];

foreach ($statement->fetchAll() as $item) {
    $itemsById[(int) $item['id']] = $item;
}

// Generate image embeddings.
$imageItems = array_values($itemsById);

$imageEmbeddings = campus_ml_image_embeddings($imageItems);

echo "Image embeddings generated: "
    . count($imageEmbeddings)
    . PHP_EOL;

// Prepare the CSV destination.
$outputDirectory = dirname(__DIR__) . '/ai/training';

if (!is_dir($outputDirectory)) {
    throw new RuntimeException(
        'Training directory does not exist: ' . $outputDirectory
    );
}

$outputPath = $outputDirectory . '/training_data.csv';

$csv = fopen($outputPath, 'w');

if ($csv === false) {
    throw new RuntimeException('Could not create training CSV.');
}

// Write the CSV header.
$headers = array_merge(
    ['lost_id', 'found_id'],
    $features,
    ['is_match']
);

fputcsv($csv, $headers);

$exportedCount = 0;

foreach ($pairs as [$lostId, $foundId, $label]) {
    if (!isset($itemsById[$lostId], $itemsById[$foundId])) {
        fclose($csv);

        throw new RuntimeException(
            "Reports {$lostId}/{$foundId} were not found."
        );
    }

    $lost = $itemsById[$lostId];
    $found = $itemsById[$foundId];

    if (
        $lost['item_type'] !== 'lost'
        || $found['item_type'] !== 'found'
    ) {
        fclose($csv);

        throw new RuntimeException(
            "Invalid lost/found order for pair {$lostId}/{$foundId}."
        );
    }

    $extractedFeatures = campus_rf_extract_features(
        $lost,
        $found,
        $imageEmbeddings
    );

    $row = [$lostId, $foundId];

    foreach ($features as $featureName) {
        $row[] = $extractedFeatures[$featureName] ?? '';
    }

    $row[] = $label;

    if (fputcsv($csv, $row) === false) {
        fclose($csv);

        throw new RuntimeException('Failed to write a CSV row.');
    }

    $exportedCount++;

    echo "Exported pair {$lostId}/{$foundId} "
        . "(label: {$label})"
        . PHP_EOL;
}

fclose($csv);

echo PHP_EOL;
echo "Training data export completed." . PHP_EOL;
echo "Total exported pairs: {$exportedCount}" . PHP_EOL;
echo "CSV saved to: {$outputPath}" . PHP_EOL;
