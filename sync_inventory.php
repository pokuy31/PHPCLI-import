#!/usr/bin/env php
<?php
/**
 * Inventory Sync CLI Tool
 * 
 * Ingests vendor CSV, validates rows, upserts valid data into DB,
 * and writes exceptions CSV for invalid rows.
 * 
 * Usage: php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/tmp/inventory.db" [--dry-run]
 */

class InventorySyncCLI {
    private $csvPath;
    private $dsn;
    private $dryRun = false;
    private $pdo;
    private $validRows = [];
    private $invalidRows = [];
    private $stats = [
        'total' => 0,
        'valid' => 0,
        'invalid' => 0,
        'inserted' => 0,
        'updated' => 0,
        'skipped' => 0
    ];

    public function __construct($argv) {
        $this->parseArguments($argv);
    }

    private function parseArguments($argv) {
        $options = getopt('', ['csv:', 'dsn:', 'dry-run']);
        
        if (!isset($options['csv']) || !isset($options['dsn'])) {
            $this->showUsage();
            exit(1);
        }

        $this->csvPath = $options['csv'];
        $this->dsn = $options['dsn'];
        $this->dryRun = isset($options['dry-run']);

        if (!file_exists($this->csvPath)) {
            $this->error("CSV file not found: {$this->csvPath}");
            exit(1);
        }
    }

    private function showUsage() {
        echo "Usage: php sync_inventory.php --csv=<path> --dsn=<connection> [--dry-run]\n";
        echo "\nOptions:\n";
        echo "  --csv=<path>        Path to CSV file\n";
        echo "  --dsn=<connection>  Database DSN (e.g., sqlite:/tmp/inventory.db)\n";
        echo "  --dry-run           Validate only, don't write to database\n";
        echo "\nExample:\n";
        echo "  php sync_inventory.php --csv=data/products_sample.csv --dsn=\"sqlite:/tmp/inventory.db\"\n";
    }

    private function log($message) {
        echo "[" . date('Y-m-d H:i:s') . "] " . $message . "\n";
    }

    private function error($message) {
        fwrite(STDERR, "ERROR: " . $message . "\n");
    }

    public function run() {
        $this->log("Starting inventory sync...");
        $this->log("CSV: {$this->csvPath}");
        $this->log("DSN: {$this->dsn}");
        
        if ($this->dryRun) {
            $this->log("DRY RUN MODE - No database changes will be made");
        }

        // Initialize database
        if (!$this->dryRun) {
            $this->initDatabase();
        }

        // Read and validate CSV
        $this->processCSV();

        // Write exceptions
        $this->writeExceptions();

        // Upsert valid rows
        if (!$this->dryRun && count($this->validRows) > 0) {
            $this->upsertData();
        }

        // Show summary
        $this->showSummary();

        $this->log("Sync complete!");
    }

    private function initDatabase() {
        try {
            $this->pdo = new PDO($this->dsn);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            // Create table if not exists
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS inventory (
                    sku TEXT PRIMARY KEY,
                    title TEXT NOT NULL,
                    quantity INTEGER NOT NULL,
                    cost REAL NOT NULL,
                    updated_at TEXT NOT NULL
                )
            ");
            
            $this->log("Database initialized successfully");
        } catch (PDOException $e) {
            $this->error("Database connection failed: " . $e->getMessage());
            exit(1);
        }
    }

    private function processCSV() {
        $this->log("Processing CSV file...");
        
        $handle = fopen($this->csvPath, 'r');
        if (!$handle) {
            $this->error("Failed to open CSV file");
            exit(1);
        }

        // Read header
        $header = fgetcsv($handle);
        if (!$header) {
            $this->error("CSV file is empty");
            exit(1);
        }

        // Normalize header (trim whitespace)
        $header = array_map('trim', $header);

        // Validate required columns exist
        $requiredColumns = ['sku', 'title', 'quantity', 'cost', 'updated_at'];
        $missingColumns = array_diff($requiredColumns, $header);
        if (!empty($missingColumns)) {
            $this->error("Missing required columns: " . implode(', ', $missingColumns));
            exit(1);
        }

        $rowNumber = 1; // Header is row 1, data starts at row 2

        while (($data = fgetcsv($handle)) !== false) {
            $rowNumber++;
            $this->stats['total']++;

            // Skip empty rows
            if (empty(array_filter($data))) {
                continue;
            }

            // Map data to associative array
            $row = [];
            foreach ($header as $index => $column) {
                $row[$column] = isset($data[$index]) ? trim($data[$index]) : '';
            }

            // Validate row
            $errors = $this->validateRow($row);

            if (empty($errors)) {
                $this->validRows[] = [
                    'sku' => $row['sku'],
                    'title' => $row['title'],
                    'quantity' => (int)$row['quantity'],
                    'cost' => (float)$row['cost'],
                    'updated_at' => $row['updated_at']
                ];
                $this->stats['valid']++;
            } else {
                $this->invalidRows[] = [
                    'row_number' => $rowNumber,
                    'data' => $row,
                    'errors' => implode('; ', $errors)
                ];
                $this->stats['invalid']++;
            }
        }

        fclose($handle);
        $this->log("CSV processing complete");
    }

    private function validateRow($row) {
        $errors = [];

        // Validate SKU (3-64 characters)
        if (empty($row['sku'])) {
            $errors[] = "SKU is required";
        } elseif (strlen($row['sku']) < 3) {
            $errors[] = "SKU must be at least 3 characters";
        } elseif (strlen($row['sku']) > 64) {
            $errors[] = "SKU must not exceed 64 characters";
        }

        // Validate title (non-empty)
        if (empty($row['title'])) {
            $errors[] = "Title is required";
        }

        // Validate quantity (integer >= 0)
        if (!isset($row['quantity']) || $row['quantity'] === '') {
            $errors[] = "Quantity is required";
        } elseif (!is_numeric($row['quantity']) || (int)$row['quantity'] != $row['quantity']) {
            $errors[] = "Quantity must be an integer";
        } elseif ((int)$row['quantity'] < 0) {
            $errors[] = "Quantity must be >= 0";
        }

        // Validate cost (decimal >= 0)
        if (!isset($row['cost']) || $row['cost'] === '') {
            $errors[] = "Cost is required";
        } elseif (!is_numeric($row['cost'])) {
            $errors[] = "Cost must be a number";
        } elseif ((float)$row['cost'] < 0) {
            $errors[] = "Cost must be >= 0";
        }

        // Validate updated_at (ISO-8601 format)
        if (empty($row['updated_at'])) {
            $errors[] = "Updated_at is required";
        } elseif (!$this->isValidISO8601($row['updated_at'])) {
            $errors[] = "Updated_at must be valid ISO-8601 format";
        }

        return $errors;
    }

    private function isValidISO8601($dateString) {
        // Try to parse ISO-8601 format
        $date = DateTime::createFromFormat(DateTime::ATOM, $dateString);
        if ($date && $date->format(DateTime::ATOM) === $dateString) {
            return true;
        }

        // Try alternative ISO-8601 formats
        $formats = [
            'Y-m-d\TH:i:sP',
            'Y-m-d\TH:i:s\Z',
            'Y-m-d\TH:i:s.uP',
            'Y-m-d\TH:i:s.u\Z'
        ];

        foreach ($formats as $format) {
            $date = DateTime::createFromFormat($format, $dateString);
            if ($date && $date->format($format) === $dateString) {
                return true;
            }
        }

        return false;
    }

    private function writeExceptions() {
        if (empty($this->invalidRows)) {
            $this->log("No exceptions to write");
            return;
        }

        $exceptionsPath = 'out/exceptions.csv';
        $this->log("Writing exceptions to {$exceptionsPath}...");

        $handle = fopen($exceptionsPath, 'w');
        if (!$handle) {
            $this->error("Failed to create exceptions file");
            return;
        }

        // Write header
        fputcsv($handle, ['row_number', 'sku', 'title', 'quantity', 'cost', 'updated_at', 'errors']);

        // Write invalid rows
        foreach ($this->invalidRows as $invalid) {
            $row = $invalid['data'];
            fputcsv($handle, [
                $invalid['row_number'],
                $row['sku'] ?? '',
                $row['title'] ?? '',
                $row['quantity'] ?? '',
                $row['cost'] ?? '',
                $row['updated_at'] ?? '',
                $invalid['errors']
            ]);
        }

        fclose($handle);
        $this->log("Exceptions written successfully");
    }

    private function upsertData() {
        $this->log("Upserting valid rows to database...");

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("
                INSERT INTO inventory (sku, title, quantity, cost, updated_at)
                VALUES (:sku, :title, :quantity, :cost, :updated_at)
                ON CONFLICT(sku) DO UPDATE SET
                    title = excluded.title,
                    quantity = excluded.quantity,
                    cost = excluded.cost,
                    updated_at = excluded.updated_at
                WHERE excluded.updated_at >= inventory.updated_at
            ");

            foreach ($this->validRows as $row) {
                // Check if this is an insert or update (for stats)
                $existingStmt = $this->pdo->prepare("SELECT updated_at FROM inventory WHERE sku = :sku");
                $existingStmt->execute([':sku' => $row['sku']]);
                $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

                $stmt->execute([
                    ':sku' => $row['sku'],
                    ':title' => $row['title'],
                    ':quantity' => $row['quantity'],
                    ':cost' => $row['cost'],
                    ':updated_at' => $row['updated_at']
                ]);

                if (!$existing) {
                    $this->stats['inserted']++;
                } elseif ($row['updated_at'] >= $existing['updated_at']) {
                    $this->stats['updated']++;
                } else {
                    $this->stats['skipped']++;
                }
            }

            $this->pdo->commit();
            $this->log("Database upsert complete");
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            $this->error("Database upsert failed: " . $e->getMessage());
            exit(1);
        }
    }

    private function showSummary() {
        $this->log("\n=== SUMMARY ===");
        $this->log("Total rows processed: {$this->stats['total']}");
        $this->log("Valid rows: {$this->stats['valid']}");
        $this->log("Invalid rows: {$this->stats['invalid']}");
        
        if (!$this->dryRun) {
            $this->log("Inserted: {$this->stats['inserted']}");
            $this->log("Updated: {$this->stats['updated']}");
            $this->log("Skipped (older): {$this->stats['skipped']}");
        }
        
        $this->log("===============\n");
    }
}

// Run the CLI
if (php_sapi_name() === 'cli') {
    $cli = new InventorySyncCLI($argv);
    $cli->run();
}

