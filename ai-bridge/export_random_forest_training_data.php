<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app.php';
require_once __DIR__ . '/random_forest_features.php';

$database = campus_db();

// Only use pairs whose physical identity has been verified.

$pairs = [
    // MATCH = 1

    [1, 2, 1],       // Backpack
    [3, 4, 1],       // Rubber Shoes
    [14, 15, 1],     // AirPods Pro
    [20, 19, 1],     // Green Table Tennis Paddle
    [24, 25, 1],     // White iPad with Pink Case
    [29, 46, 1],     // Blue AirPods

    [55, 56, 1],     // White Handbag
    [57, 58, 1],     // Brown LV Bag
    [59, 60, 1],     // Black MCM Handbag
    [61, 62, 1],     // Red and White Mirror
    [63, 64, 1],     // Prada Black Bag
    [65, 66, 1],     // Small Black Speaker
    [67, 68, 1],     // Tiffany Blue Tumbler
    [69, 70, 1],     // White Yankees Cap
    [71, 72, 1],     // White Anime Hoodie

    [101, 102, 1],   // Perfect in Pink Perfume
    [99, 100, 1],    // White iPad with Yellow Case
    [97, 98, 1],     // White Scissors
    [95, 96, 1],     // Black Glasses
    [93, 94, 1],     // Pink McDonald's Mug
    [91, 92, 1],     // Small White Speaker
    [89, 90, 1],     // Pink Purse
    [87, 88, 1],     // Black and White Headband
    [85, 86, 1],     // Green Bag with ID
    [83, 84, 1],     // Fish-Style Wallet

    // NON-MATCH = 0

    [5, 7, 0],       // Adidas Shoes
    [8, 9, 0],       // Water Bottles
    [11, 10, 0],     // Ballpens
    [13, 12, 0],     // Socks
    [16, 17, 0],     // Black Bags
    [23, 22, 0],     // iPhones
    [27, 28, 0],     // Shades
    [29, 26, 0],     // Blue AirPods vs Blue Earphones
    [30, 31, 0],     // Chargers
    [73, 74, 0],     // Cellphones

    [119, 120, 0],   // Yellow vs Pink Slippers
    [117, 118, 0],   // Green vs Gold Paper Bags
    [115, 116, 0],   // Nike Shoes
    [113, 114, 0],   // Nike Basketball Shoes
    [111, 112, 0],   // JBL Speakers
    [109, 110, 0],   // Silver vs Gold Ballpens
    [107, 108, 0],   // Huawei vs MacBook
    [105, 106, 0],   // Basketball Shoes
    [103, 104, 0],   // Portable Cookers
    [121, 122, 0],   // Black Jackets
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
