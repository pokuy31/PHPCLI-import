#!/bin/bash
# Helper script to run inventory sync with Docker

# Colors for output
GREEN='\033[0;32m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}Inventory Sync - Docker Runner${NC}"
echo ""

# Create db directory if it doesn't exist
mkdir -p db

# Check if image exists, if not build it
if [[ "$(docker images -q inventory-sync 2> /dev/null)" == "" ]]; then
  echo -e "${GREEN}Building Docker image...${NC}"
  docker build -t inventory-sync .
  echo ""
fi

# Default values
CSV_FILE="${1:-data/products_sample.csv}"
DB_PATH="${2:-/app/db/inventory.db}"
DRY_RUN="${3}"

# Build command
CMD="php sync_inventory.php --csv=${CSV_FILE} --dsn=sqlite:${DB_PATH}"

if [ "$DRY_RUN" == "--dry-run" ]; then
  CMD="${CMD} --dry-run"
fi

echo -e "${GREEN}Running inventory sync...${NC}"
echo "CSV: ${CSV_FILE}"
echo "DB: ${DB_PATH}"
echo ""

# Run with docker-compose
docker-compose run --rm inventory-sync ${CMD}

echo ""
echo -e "${GREEN}Done!${NC}"
echo ""
echo "Check results:"
echo "  - Exceptions: cat out/exceptions.csv"
echo "  - Database: docker run --rm -v \$(pwd)/db:/app/db inventory-sync sqlite3 ${DB_PATH} 'SELECT * FROM inventory;'"

