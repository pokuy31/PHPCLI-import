# Use official PHP CLI image
FROM php:8.2-cli

# Install system dependencies
RUN apt-get update && apt-get install -y \
    sqlite3 \
    libsqlite3-dev \
    && rm -rf /var/lib/apt/lists/*

# Enable PDO SQLite extension (usually enabled by default, but ensure it)
RUN docker-php-ext-install pdo pdo_sqlite

# Set working directory
WORKDIR /app

# Copy application files
COPY sync_inventory.php /app/
COPY data/ /app/data/

# Create output directory
RUN mkdir -p /app/out

# Make the script executable
RUN chmod +x /app/sync_inventory.php

# Set default command to show usage
CMD ["php", "sync_inventory.php"]

