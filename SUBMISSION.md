# Inventory Sync CLI - Submission Summary

## Project Overview

This is a PHP CLI tool that ingests vendor CSV files, validates data, upserts valid records into a database, and reports invalid rows to an exceptions file.

## Deliverables

### Core Requirements ✅

1. **CSV Validation** - Per-row validation for:

   - SKU: 3-64 characters
   - Title: non-empty string
   - Quantity: integer ≥ 0
   - Cost: decimal ≥ 0
   - Updated_at: ISO-8601 format

2. **Database Upsert** - Most-recent-wins strategy using SQLite

   - Table: `inventory(sku, title, quantity, cost, updated_at)`
   - Primary key: `sku`
   - Conflict resolution: newer `updated_at` wins

3. **Exception Reporting** - Invalid rows written to `/out/exceptions.csv`

   - Includes row number and brief error messages
   - Multiple errors per row reported together

4. **Error Handling** - Graceful handling of:
   - Duplicates (within CSV and across runs)
   - Empty/missing fields
   - Bad numbers and dates
   - Extra columns (ignored)

### Bonus Features ✅

1. **--dry-run flag** - Validates without database changes
2. **Counts and logging** - Detailed statistics and real-time logging
3. **Idempotent re-runs** - Timestamp-based conflict resolution ensures same result on multiple runs

### Additional Enhancements ✅

1. **Docker Support** - Complete containerization

   - Dockerfile with PHP 8.2 CLI
   - docker-compose.yml for easy usage
   - Helper script (run-docker.sh)
   - .dockerignore for optimized builds

2. **Comprehensive Documentation**
   - Detailed README with usage examples
   - Quick start guide
   - Design decisions and assumptions
   - Testing instructions

## Project Structure

```
MultiplyMii/
├── data/
│   └── products_sample.csv    # Sample CSV with valid/invalid test data
├── db/                         # Database directory (created at runtime)
│   └── inventory.db           # SQLite database
├── out/                        # Output directory
│   └── exceptions.csv         # Invalid rows report
├── sync_inventory.php         # Main CLI script (370 lines)
├── Dockerfile                 # Docker configuration
├── docker-compose.yml         # Docker Compose configuration
├── run-docker.sh              # Helper script for easy Docker usage
├── .dockerignore              # Docker build optimization
├── .gitignore                 # Git ignore rules
├── README.md                  # Comprehensive documentation
└── SUBMISSION.md              # This file
```

## How to Run

### Option 1: Docker (Recommended)

```bash
# Build the image
docker build -t inventory-sync .

# Run with docker-compose
docker-compose run --rm inventory-sync \
  php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/app/db/inventory.db"

# Or use the helper script
./run-docker.sh
```

### Option 2: Native PHP

```bash
php sync_inventory.php --csv=data/products_sample.csv --dsn="sqlite:/tmp/inventory.db"
```

### Command-Line Options

- `--csv=<path>` - Path to CSV file (required)
- `--dsn=<connection>` - Database DSN (required)
- `--dry-run` - Validate only, don't write to database (optional)

## Test Results

### Sample Run Output

```
[2025-11-08 15:39:01] Starting inventory sync...
[2025-11-08 15:39:01] CSV: data/products_sample.csv
[2025-11-08 15:39:01] DSN: sqlite:/app/db/inventory.db
[2025-11-08 15:39:01] Database initialized successfully
[2025-11-08 15:39:01] Processing CSV file...
[2025-11-08 15:39:01] CSV processing complete
[2025-11-08 15:39:01] Writing exceptions to out/exceptions.csv...
[2025-11-08 15:39:01] Exceptions written successfully
[2025-11-08 15:39:01] Upserting valid rows to database...
[2025-11-08 15:39:01] Database upsert complete
[2025-11-08 15:39:01]
=== SUMMARY ===
[2025-11-08 15:39:01] Total rows processed: 21
[2025-11-08 15:39:01] Valid rows: 9
[2025-11-08 15:39:01] Invalid rows: 11
[2025-11-08 15:39:01] Inserted: 8
[2025-11-08 15:39:01] Updated: 1
[2025-11-08 15:39:01] Skipped (older): 0
[2025-11-08 15:39:01] ===============
[2025-11-08 15:39:01] Sync complete!
```

### Idempotency Test (Second Run)

```
=== SUMMARY ===
Total rows processed: 21
Valid rows: 9
Invalid rows: 11
Inserted: 0
Updated: 8
Skipped (older): 1
```

✅ Confirms idempotent behavior - no new inserts, updates only when needed

### Exceptions Report

Sample from `out/exceptions.csv`:

```csv
row_number,sku,title,quantity,cost,updated_at,errors
6,AB,"Invalid SKU Too Short",10,19.99,2024-01-19T11:00:00Z,"SKU must be at least 3 characters"
8,JKL012,,30,15.99,2024-01-21T12:00:00Z,"Title is required"
10,PQR678,"Negative Quantity Product",-5,30.00,2024-01-23T13:30:00Z,"Quantity must be >= 0"
```

### Database Contents

```
ABC123|Widget Pro Updated|150|34.99|2024-01-28T10:30:00Z
XYZ789|Gadget Ultra|50|149.5|2024-01-16T14:22:00Z
DEF456|Tool Master|0|0.0|2024-01-17T09:15:00Z
...
```

## Key Design Decisions

### 1. Most-Recent-Wins Strategy

- Upsert compares `updated_at` timestamps
- Only updates if CSV row is newer or equal
- Ensures idempotent re-runs

### 2. ISO-8601 Date Validation

- Accepts multiple ISO-8601 variants
- Strict validation prevents invalid dates
- Examples: `2024-01-15T10:30:00Z`, `2024-01-15T10:30:00+00:00`

### 3. Transaction Safety

- All upserts wrapped in database transaction
- Rollback on any error ensures consistency
- No partial updates

### 4. Error Reporting

- Multiple errors per row reported together
- Row numbers match CSV file (header = row 1)
- Clear, actionable error messages

### 5. Extra Columns Handling

- Automatically ignored
- Allows flexibility in vendor CSV formats
- Only required columns processed

### 6. Docker-First Approach

- Consistent environment across systems
- No PHP installation required on host
- Easy deployment and testing

## Testing Coverage

The included `data/products_sample.csv` tests:

✅ Valid rows with various edge cases
✅ SKU validation (too short, too long, valid 3-char, valid 64-char)
✅ Title validation (empty, missing)
✅ Quantity validation (negative, non-integer, missing)
✅ Cost validation (negative, non-numeric, missing)
✅ Date validation (invalid format, missing, bad ISO-8601)
✅ Duplicate SKUs (most-recent-wins)
✅ Extra columns (ignored)
✅ Edge cases (zero quantity, zero cost)

## Assumptions

1. **Database**: SQLite chosen for simplicity (no server required)
2. **Timestamps**: ISO-8601 format required for consistency
3. **Duplicates**: Last occurrence in CSV wins for same-timestamp duplicates
4. **Empty Fields**: Treated as missing values (validation fails)
5. **Performance**: Sequential processing suitable for small-to-medium datasets
6. **Encoding**: UTF-8 assumed for CSV files

## Future Enhancements

- Batch processing for large CSVs (100k+ rows)
- Progress bar with ETA
- Email notifications on completion
- Support for multiple CSV files in one run
- Configurable validation rules via config file
- MySQL/PostgreSQL authentication in CLI args

## Requirements

- Docker 20.10+ and Docker Compose 1.29+ (recommended)
- OR PHP 7.4+ with PDO and SQLite extensions
