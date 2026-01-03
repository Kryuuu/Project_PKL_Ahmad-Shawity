<?php
require_once __DIR__ . '/includes/db.php';

try {
    $pdo = get_pdo();
    
    $newCategories = [
        'Event / Pelatihan' => 'Biaya penyelenggaraan event atau pelatihan',
        'Biaya Promosi' => 'Biaya iklan, pemasaran, dan promosi'
    ];
    
    foreach ($newCategories as $name => $desc) {
        // Check if exists
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM finance_categories WHERE name = :name");
        $stmt->execute([':name' => $name]);
        if ($stmt->fetchColumn() == 0) {
            $insert = $pdo->prepare("INSERT INTO finance_categories (name, description) VALUES (:name, :desc)");
            $insert->execute([':name' => $name, ':desc' => $desc]);
            echo "Added category: $name<br>";
        } else {
            echo "Category already exists: $name<br>";
        }
    }
    
    echo "Category update completed.";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
