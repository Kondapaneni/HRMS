#!/bin/bash
# docker-entrypoint.sh
# Generate a .env file from Render's OS environment variables so that
# PHP's Dotenv can load them into $_ENV. Apache strips OS env vars from
# child processes, and PHP's getenv() doesn't always work with envvars.

ENV_FILE="/var/www/html/.env"

# Only generate if .env doesn't already exist (i.e., we're on Render, not local dev)
if [ ! -f "$ENV_FILE" ]; then
  echo "# Auto-generated from environment variables at container startup" > "$ENV_FILE"

  ENV_VARS="APP_ENV DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD DB_SSLMODE DB_SSLROOTCERT JWT_SECRET GOOGLE_MAPS_API_KEY GOOGLE_GEOCODING_API_KEY FRONTEND_URL VITE_SUPABASE_URL VITE_SUPABASE_ANON_KEY"

  for var in $ENV_VARS; do
    val=$(printenv "$var" 2>/dev/null)
    if [ -n "$val" ]; then
      # Use single quotes to prevent phpdotenv from interpreting $ and other specials
      # Escape any existing single quotes in the value
      escaped_val=$(printf '%s' "$val" | sed "s/'/'\\\\''/" )
      echo "${var}='${escaped_val}'" >> "$ENV_FILE"
    fi
  done

  chown www-data:www-data "$ENV_FILE"
  chmod 600 "$ENV_FILE"
  echo "Generated .env with environment variables."
else
  echo ".env file already exists, skipping generation."
fi

# Do not expose a newly deployed service if its verified DB connection fails.
php /var/www/html/bin/database-preflight.php || exit 1

# Start Apache in foreground
exec apache2-foreground
