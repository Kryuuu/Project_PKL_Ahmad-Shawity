<?php
require_once __DIR__ . '/includes/db.php';

try {
    $pdo = get_pdo();
    $rows = $pdo->query("SELECT * FROM finance_categories")->fetchAll(PDO::FETCH_ASSOC);
    echo "<pre>";
    print_r($rows);
    echo "</pre>";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
