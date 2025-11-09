# Inventory Sync CLI Tool

A PHP command-line tool that ingests vendor CSV files, validates data, upserts valid records into a database, and reports invalid rows to an exceptions file.

## Quick Start

```bash
# Clone the repository
git clone <repository-url>
cd MultiplyMii

# Build and run with Docker (recommended)
docker build -t inventory-sync .
docker-compose run --rm inventory-sync \
  php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/app/db/inventory.db"

# Check results
cat out/exceptions.csv
docker run --rm -v $(pwd)/db:/app/db inventory-sync sqlite3 /app/db/inventory.db "SELECT * FROM inventory;"
```

Or use the helper script:

```bash
./run-docker.sh
```

## Features

- ✅ CSV ingestion with header validation
- ✅ Row-level validation (SKU, title, quantity, cost, updated_at)
- ✅ Database upsert with most-recent-wins strategy
- ✅ Exception reporting to CSV
- ✅ Graceful handling of duplicates, empty fields, bad data
- ✅ Extra columns ignored automatically
- ✅ **Bonus:** `--dry-run` mode for validation without database changes
- ✅ **Bonus:** Detailed counts and logging
- ✅ **Bonus:** Idempotent re-runs (timestamp-based conflict resolution)

## Requirements

### Native PHP

- PHP 7.4 or higher
- PDO extension (included by default)
- SQLite support (for SQLite databases) or appropriate PDO driver for your database

### Docker (Recommended)

- Docker 20.10 or higher
- Docker Compose 1.29 or higher (optional, for easier usage)

## Installation

No installation required. Simply clone or download this repository.

```bash
git clone <repository-url>
cd MultiplyMii
```

## Usage

### Option 1: Using Docker (Recommended)

Docker provides a consistent environment without requiring PHP installation on your host machine.

#### Build the Docker image

```bash
docker build -t inventory-sync .
```

#### Run with Docker

```bash
# Basic usage
docker run --rm \
  -v $(pwd)/data:/app/data \
  -v $(pwd)/out:/app/out \
  -v $(pwd)/db:/app/db \
  inventory-sync \
  php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/app/db/inventory.db"

# With dry-run
docker run --rm \
  -v $(pwd)/data:/app/data \
  -v $(pwd)/out:/app/out \
  -v $(pwd)/db:/app/db \
  inventory-sync \
  php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/app/db/inventory.db" --dry-run
```

#### Using Docker Compose (Easier)

```bash
# Run with docker-compose
docker-compose run --rm inventory-sync \
  php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/app/db/inventory.db"

# With dry-run
docker-compose run --rm inventory-sync \
  php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/app/db/inventory.db" --dry-run
```

**Note:** The `db` directory will be created automatically to persist your SQLite database between runs.

### Option 2: Using Native PHP

#### Basic Usage

```bash
php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/tmp/inventory.db"
```

#### With Dry Run (Validation Only)

```bash
php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/tmp/inventory.db" --dry-run
```

## Command-Line Options

| Option      | Required | Description                                 |
| ----------- | -------- | ------------------------------------------- |
| `--csv`     | Yes      | Path to the CSV file to process             |
| `--dsn`     | Yes      | Database connection string (PDO DSN format) |
| `--dry-run` | No       | Validate only, don't write to database      |

### DSN Examples

**SQLite:**

```bash
--dsn="sqlite:/tmp/inventory.db"
--dsn="sqlite:/path/to/database.db"
```

**MySQL:**

```bash
--dsn="mysql:host=localhost;dbname=inventory;charset=utf8mb4"
# Note: You'll need to set PDO username/password in the code for MySQL
```

**PostgreSQL:**

```bash
--dsn="pgsql:host=localhost;dbname=inventory"
```

## CSV Format

### Required Columns

The CSV must contain these columns (order doesn't matter):

- `sku` - Product SKU (3-64 characters)
- `title` - Product title (non-empty string)
- `quantity` - Stock quantity (integer ≥ 0)
- `cost` - Product cost (decimal ≥ 0)
- `updated_at` - Last update timestamp (ISO-8601 format)

### Example CSV

```csv
sku,title,quantity,cost,updated_at,extra_column
ABC123,Widget Pro,100,29.99,2024-01-15T10:30:00Z,ignored
XYZ789,Gadget Ultra,50,149.50,2024-01-16T14:22:00Z,also_ignored
DEF456,Tool Master,0,0.00,2024-01-17T09:15:00Z,extra_data
```

Extra columns are automatically ignored.

## Validation Rules

| Field        | Rules                                                          |
| ------------ | -------------------------------------------------------------- |
| `sku`        | Required, 3-64 characters                                      |
| `title`      | Required, non-empty                                            |
| `quantity`   | Required, integer, ≥ 0                                         |
| `cost`       | Required, numeric (decimal), ≥ 0                               |
| `updated_at` | Required, valid ISO-8601 format (e.g., `2024-01-15T10:30:00Z`) |

### Invalid Row Handling

Invalid rows are:

- Written to `out/exceptions.csv` with row number and error messages
- Not inserted into the database
- Counted in the summary statistics

## Database Schema

The tool automatically creates the `inventory` table if it doesn't exist:

```sql
CREATE TABLE IF NOT EXISTS inventory (
    sku TEXT PRIMARY KEY,
    title TEXT NOT NULL,
    quantity INTEGER NOT NULL,
    cost REAL NOT NULL,
    updated_at TEXT NOT NULL
)
```

## Upsert Strategy (Most-Recent-Wins)

When a SKU already exists in the database:

- If the CSV row has a **newer or equal** `updated_at` timestamp → **UPDATE**
- If the CSV row has an **older** `updated_at` timestamp → **SKIP** (no change)

This ensures idempotent re-runs: running the same CSV multiple times produces the same result.

## Output

### Console Output

The tool provides real-time logging:

```
[2024-01-15 10:30:00] Starting inventory sync...
[2024-01-15 10:30:00] CSV: data/products_sample.csv
[2024-01-15 10:30:00] DSN: sqlite:/tmp/inventory.db
[2024-01-15 10:30:00] Database initialized successfully
[2024-01-15 10:30:00] Processing CSV file...
[2024-01-15 10:30:00] CSV processing complete
[2024-01-15 10:30:00] Writing exceptions to out/exceptions.csv...
[2024-01-15 10:30:00] Exceptions written successfully
[2024-01-15 10:30:00] Upserting valid rows to database...
[2024-01-15 10:30:00] Database upsert complete
[2024-01-15 10:30:00]
=== SUMMARY ===
[2024-01-15 10:30:00] Total rows processed: 19
[2024-01-15 10:30:00] Valid rows: 11
[2024-01-15 10:30:00] Invalid rows: 8
[2024-01-15 10:30:00] Inserted: 10
[2024-01-15 10:30:00] Updated: 1
[2024-01-15 10:30:00] Skipped (older): 0
[2024-01-15 10:30:00] ===============

[2024-01-15 10:30:00] Sync complete!
```

### Exceptions File

Invalid rows are written to `out/exceptions.csv`:

```csv
row_number,sku,title,quantity,cost,updated_at,errors
6,AB,Invalid SKU Too Short,10,19.99,2024-01-19T11:00:00Z,SKU must be at least 3 characters
8,JKL012,,30,15.99,2024-01-21T12:00:00Z,Title is required
10,PQR678,Negative Quantity Product,-5,30.00,2024-01-23T13:30:00Z,Quantity must be >= 0
```

## Design Decisions & Assumptions

### 1. **ISO-8601 Date Format**

- Accepts multiple ISO-8601 variants: `2024-01-15T10:30:00Z`, `2024-01-15T10:30:00+00:00`, etc.
- Strict validation ensures only valid dates are accepted
- Invalid dates like `2024-13-45T99:99:99Z` are rejected

### 2. **Duplicate Handling**

- Duplicates within the same CSV: Last occurrence wins (processed sequentially)
- Duplicates across runs: Most recent `updated_at` wins (idempotent)

### 3. **Empty/Missing Fields**

- Empty strings treated as missing values
- Missing values fail validation with specific error messages

### 4. **Extra Columns**

- Automatically ignored (only required columns are processed)
- Allows flexibility in vendor CSV formats

### 5. **Database Choice**

- SQLite used for simplicity (no server required)
- Easily adaptable to MySQL, PostgreSQL, etc. via DSN

### 6. **Transaction Safety**

- All upserts wrapped in a transaction
- Rollback on any error ensures data consistency

### 7. **Error Reporting**

- Multiple errors per row reported together (semicolon-separated)
- Row numbers match the CSV file (header = row 1, data starts at row 2)

### 8. **Performance**

- Processes rows sequentially (suitable for small-to-medium datasets)
- For large datasets (100k+ rows), consider batch processing

## Testing

A sample CSV file is included at `data/products_sample.csv` with:

- ✅ Valid rows (various edge cases)
- ❌ Invalid rows (all validation scenarios)
- 🔄 Duplicate SKUs (to test upsert logic)

### Run Test with Docker

```bash
# Create db directory for persistent storage
mkdir -p db

# Clean test
rm -f db/inventory.db out/exceptions.csv

# Build the image
docker build -t inventory-sync .

# First run
docker-compose run --rm inventory-sync \
  php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/app/db/inventory.db"

# Verify idempotency (should show updates/skips)
docker-compose run --rm inventory-sync \
  php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/app/db/inventory.db"

# Dry run test
docker-compose run --rm inventory-sync \
  php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/app/db/inventory.db" --dry-run
```

### Run Test with Native PHP

```bash
# Clean test
rm -f /tmp/inventory.db out/exceptions.csv

# First run
php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/tmp/inventory.db"

# Verify idempotency (should show updates/skips)
php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/tmp/inventory.db"

# Dry run test
php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/tmp/inventory.db" --dry-run
```

### Verify Results

```bash
# Check exceptions
cat out/exceptions.csv

# Query database (SQLite) - Docker
docker run --rm -v $(pwd)/db:/app/db inventory-sync sqlite3 /app/db/inventory.db "SELECT * FROM inventory;"

# Query database (SQLite) - Native
sqlite3 /tmp/inventory.db "SELECT * FROM inventory;"
```

## Project Structure

```
MultiplyMii/
├── data/
│   └── products_sample.csv    # Sample CSV with test data
├── out/
│   └── exceptions.csv         # Generated exceptions file
├── sync_inventory.php         # Main CLI script
└── README.md                  # This file
```

## Error Handling

The tool handles errors gracefully:

- **Missing CSV file**: Exits with error message
- **Missing required columns**: Exits with error message
- **Database connection failure**: Exits with error message
- **Invalid rows**: Logged to exceptions.csv, processing continues
- **Database errors during upsert**: Transaction rollback, exits with error

## Limitations & Future Enhancements

### Current Limitations

- Sequential processing (not optimized for very large files)
- Basic ISO-8601 validation (doesn't validate timezone semantics)
- No progress bar for large files

### Potential Enhancements

- Batch processing for large CSVs (e.g., 1000 rows at a time)
- Progress bar with ETA
- Email notifications on completion
- Support for multiple CSV files in one run
- Configurable validation rules via config file
- Support for MySQL/PostgreSQL authentication in CLI args
