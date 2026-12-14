-- SELHOMES - migration 003: rename categories -> property_categories so the app can share
-- a database with other projects that already have a "categories" table (school server).
-- AI assistance: drafted with Claude (Anthropic); see docs/AI-DECLARATION.md.
RENAME TABLE categories TO property_categories;
