<?php
/*
 * SELHOMES — property listings: public search and staff management.
 * Public queries only ever return publication_status = 'published'.
 * All filters are parameterised; sort orders come from a fixed allowlist.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with database queries, listing management and filtering logic.
 * Human contribution (as reported): Established property categories, publication requirements and required listing information.
 */

declare(strict_types=1);

const CURRENCIES = ['GHS', 'USD'];
const AVAILABILITY = ['available' => 'Available', 'reserved' => 'Reserved', 'sold' => 'Sold'];
const PUBLICATION = ['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'];
const PUBLIC_SORTS = [
    'featured'   => 'p.featured DESC, p.published_at DESC, p.id DESC',
    'newest'     => 'p.published_at DESC, p.id DESC',
    // Prices in different currencies are never compared: group by currency first.
    'price-asc'  => 'p.currency ASC, p.price ASC, p.id ASC',
    'price-desc' => 'p.currency ASC, p.price DESC, p.id DESC',
];
const PAGE_SIZE_DEFAULT = 12;
const PAGE_SIZE_MAX = 48;

function categories(): array
{
    static $rows = null;
    return $rows ??= db_all('SELECT id, name FROM property_categories ORDER BY id');
}

function communities(): array
{
    static $rows = null;
    return $rows ??= db_all('SELECT id, name, region FROM communities ORDER BY name');
}

/** Read and validate the public search query string. Invalid values fall back to "all". */
function public_filters(array $get): array
{
    $categoryNames = array_column(categories(), 'name');
    $communityNames = array_column(communities(), 'name');
    $str = static fn (string $k) => isset($get[$k]) && is_string($get[$k]) ? trim($get[$k]) : '';

    $q = $str('q');
    $q = preg_match('/[\x00-\x1F\x7F]/', $q) ? '' : mb_substr($q, 0, 100);
    $page = ctype_digit($str('page')) ? (int) $str('page') : 1;

    return [
        'category'  => in_array($str('category'), $categoryNames, true) ? $str('category') : '',
        'community' => in_array($str('community'), $communityNames, true) ? $str('community') : '',
        'currency'  => in_array($str('currency'), CURRENCIES, true) ? $str('currency') : '',
        'q'         => $q,
        'sort'      => array_key_exists($str('sort'), PUBLIC_SORTS) ? $str('sort') : 'featured',
        // '' = homes for sale (available or reserved); 'sold' = sold homes only.
        'status'    => $str('status') === 'sold' ? 'sold' : '',
        'page'      => max(1, min($page, 500)),
    ];
}

/** Columns every listing card needs, plus the cover image (lowest sort_order). */
const CARD_SELECT = "p.id, p.title, p.property_type, p.location_detail, p.price, p.currency,
    p.bedrooms, p.bathrooms, p.size_value, p.size_unit, p.availability, p.featured, p.published_at,
    p.verified_at, c.name AS category, m.name AS community,
    (SELECT i.storage_key FROM property_images i WHERE i.property_id = p.id ORDER BY i.sort_order LIMIT 1) AS cover_key,
    (SELECT i.alt_text FROM property_images i WHERE i.property_id = p.id ORDER BY i.sort_order LIMIT 1) AS cover_alt";

function search_published(array $f, int $perPage = PAGE_SIZE_DEFAULT): array
{
    $perPage = max(1, min($perPage, PAGE_SIZE_MAX));
    $where = ["p.publication_status = 'published'"];
    $where[] = ($f['status'] ?? '') === 'sold' ? "p.availability = 'sold'" : "p.availability <> 'sold'";
    $params = [];
    if ($f['category'] !== '') {
        $where[] = 'c.name = ?';
        $params[] = $f['category'];
    }
    if ($f['community'] !== '') {
        $where[] = 'm.name = ?';
        $params[] = $f['community'];
    }
    if ($f['currency'] !== '') {
        $where[] = 'p.currency = ?';
        $params[] = $f['currency'];
    }
    if ($f['q'] !== '') {
        // One bracketed OR group, joined to the other filters with AND.
        $like = '%' . like_escape($f['q']) . '%';
        $where[] = '(p.title LIKE ? OR p.location_detail LIKE ? OR m.name LIKE ? OR p.property_type LIKE ?)';
        array_push($params, $like, $like, $like, $like);
    }
    $from = 'FROM properties p JOIN property_categories c ON c.id = p.category_id JOIN communities m ON m.id = p.community_id
             WHERE ' . implode(' AND ', $where);

    $total = (int) db_value("SELECT COUNT(*) $from", $params);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($f['page'], $pages);
    $offset = ($page - 1) * $perPage;
    $order = PUBLIC_SORTS[$f['sort']]; // from the allowlist, never from user text

    // LIMIT/OFFSET are integers computed above, not user strings.
    $items = db_all("SELECT " . CARD_SELECT . " $from ORDER BY $order LIMIT $perPage OFFSET $offset", $params);
    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

function featured_properties(int $limit = 6): array
{
    return db_all(
        "SELECT " . CARD_SELECT . " FROM properties p
           JOIN property_categories c ON c.id = p.category_id JOIN communities m ON m.id = p.community_id
          WHERE p.publication_status = 'published' AND p.featured = 1 AND p.availability <> 'sold'
          ORDER BY p.published_at DESC, p.id DESC LIMIT " . (int) $limit
    );
}

/** "New" is derived from published_at, not stored as a separate flag. */
function new_listings(int $limit = 6): array
{
    return db_all(
        "SELECT " . CARD_SELECT . " FROM properties p
           JOIN property_categories c ON c.id = p.category_id JOIN communities m ON m.id = p.community_id
          WHERE p.publication_status = 'published' AND p.availability <> 'sold'
            AND p.published_at >= UTC_TIMESTAMP() - INTERVAL ? DAY
          ORDER BY p.published_at DESC, p.id DESC LIMIT " . (int) $limit,
        [(int) config('NEW_LISTING_DAYS')]
    );
}

/** Sold listings for the homepage "Recently Sold" section. */
function recently_sold(int $limit = 3): array
{
    return db_all(
        "SELECT " . CARD_SELECT . " FROM properties p
           JOIN property_categories c ON c.id = p.category_id JOIN communities m ON m.id = p.community_id
          WHERE p.publication_status = 'published' AND p.availability = 'sold'
          ORDER BY p.updated_at DESC, p.id DESC LIMIT " . (int) $limit
    );
}

function is_new_listing(array $property): bool
{
    if (empty($property['published_at']) || ($property['availability'] ?? '') === 'sold') {
        return false;
    }
    return strtotime($property['published_at'] . ' UTC') >= time() - 86400 * (int) config('NEW_LISTING_DAYS');
}

/** A published listing with images and features, or null (callers return 404). */
function published_property(int $id): ?array
{
    $property = db_one(
        "SELECT p.*, c.name AS category, m.name AS community, m.region
           FROM properties p JOIN property_categories c ON c.id = p.category_id JOIN communities m ON m.id = p.community_id
          WHERE p.id = ? AND p.publication_status = 'published'",
        [$id]
    );
    if ($property === null) {
        return null;
    }
    $property['images'] = property_images($id);
    $property['features'] = property_features($id);
    return $property;
}

function property_images(int $propertyId): array
{
    return db_all(
        'SELECT id, storage_key, width, height, alt_text, sort_order FROM property_images WHERE property_id = ? ORDER BY sort_order',
        [$propertyId]
    );
}

function property_features(int $propertyId): array
{
    return array_column(db_all('SELECT feature FROM property_features WHERE property_id = ? ORDER BY feature', [$propertyId]), 'feature');
}

/** Card/listing images are served by image.php, never from a public directory listing. */
function listing_image_url(string $key, string $size = 'thumb'): string
{
    return url('image.php', ['k' => $key, 's' => $size]);
}

/* ======================= staff-side management ======================= */

function admin_property(int $id): ?array
{
    $property = db_one(
        'SELECT p.*, c.name AS category, m.name AS community, m.region FROM properties p
           JOIN property_categories c ON c.id = p.category_id JOIN communities m ON m.id = p.community_id WHERE p.id = ?',
        [$id]
    );
    if ($property) {
        $property['images'] = property_images($id);
        $property['features'] = property_features($id);
    }
    return $property;
}

const PROPERTY_FORM_FIELDS = [
    '_csrf', 'id', 'version', 'title', 'property_type', 'category_id', 'community_id', 'location_detail',
    'description', 'price', 'currency', 'bedrooms', 'bathrooms', 'size_value', 'size_unit',
    'availability', 'features',
];

/** Validate the add/edit property form. Returns [clean data, errors]. */
function validate_property_form(array $src): array
{
    $errors = [];
    $d = [];
    $d['title'] = input_text($src, 'title', 'Title', 160, true, $errors);
    $d['property_type'] = input_text($src, 'property_type', 'Property type', 80, true, $errors);
    $d['location_detail'] = input_text($src, 'location_detail', 'Location', MAX_LOCATION, true, $errors);
    $d['description'] = input_text($src, 'description', 'Description', MAX_MESSAGE, true, $errors, true);
    $d['category_id'] = input_int($src, 'category_id', 'Category', 1, PHP_INT_MAX >> 32, true, $errors);
    $d['community_id'] = input_int($src, 'community_id', 'Community', 1, PHP_INT_MAX >> 32, true, $errors);
    $d['price'] = input_decimal($src, 'price', 'Price', true, $errors);
    $d['currency'] = input_enum($src, 'currency', 'currency', CURRENCIES, true, $errors);
    $d['bedrooms'] = input_int($src, 'bedrooms', 'Bedrooms', 0, 50, false, $errors);
    $d['bathrooms'] = input_half_number($src, 'bathrooms', 'Bathrooms', 50, $errors);
    $d['size_value'] = input_decimal($src, 'size_value', 'Size', false, $errors, '9999999999.99');
    $d['size_unit'] = input_enum($src, 'size_unit', 'size unit', array_keys(SIZE_UNITS), false, $errors);
    $d['availability'] = input_enum($src, 'availability', 'availability', array_keys(AVAILABILITY), true, $errors);

    if ($d['category_id'] !== null && !in_array($d['category_id'], array_map('intval', array_column(categories(), 'id')), true)) {
        $errors['category_id'] = 'Choose a valid category.';
    }
    if ($d['community_id'] !== null && !in_array($d['community_id'], array_map('intval', array_column(communities(), 'id')), true)) {
        $errors['community_id'] = 'Choose a valid community.';
    }
    if (($d['size_value'] === null) !== ($d['size_unit'] === null) && !isset($errors['size_value'])) {
        $errors['size_unit'] = 'Give both a size and its unit, or leave both empty.';
    }
    // Cross-field rule: land listings never show bedrooms or bathrooms.
    if (category_name($d['category_id']) === 'Land' && ($d['bedrooms'] !== null || $d['bathrooms'] !== null)) {
        $errors['bedrooms'] = 'Land listings cannot have bedrooms or bathrooms.';
    }

    $featuresText = input_text($src, 'features', 'Features', 6000, false, $errors, true);
    $features = [];
    foreach (preg_split('/\n/', $featuresText) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (mb_strlen($line) > 120) {
            $errors['features'] = 'Each feature must be 120 characters or fewer.';
        }
        $features[mb_strtolower($line)] = $line; // de-duplicate case-insensitively
    }
    if (count($features) > 40) {
        $errors['features'] = 'List at most 40 features.';
    }
    $d['features'] = array_values($features);
    $d['features_text'] = $featuresText;
    return [$d, $errors];
}

function category_name(?int $categoryId): ?string
{
    foreach (categories() as $c) {
        if ((int) $c['id'] === $categoryId) {
            return $c['name'];
        }
    }
    return null;
}

function create_property(array $d, int $staffId): int
{
    return db_transaction(function (PDO $pdo) use ($d, $staffId) {
        $pdo->prepare(
            "INSERT INTO properties (category_id, community_id, title, property_type, location_detail, description,
                price, currency, bedrooms, bathrooms, size_value, size_unit, availability, publication_status,
                featured, created_by, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', 0, ?, ?)"
        )->execute([
            $d['category_id'], $d['community_id'], $d['title'], $d['property_type'], $d['location_detail'],
            $d['description'], $d['price'], $d['currency'], $d['bedrooms'], $d['bathrooms'],
            $d['size_value'], $d['size_unit'], $d['availability'], $staffId, $staffId,
        ]);
        $id = (int) $pdo->lastInsertId();
        replace_features($pdo, $id, $d['features']);
        return $id;
    });
}

/**
 * Optimistic locking: the UPDATE only matches if nobody saved since the
 * form was loaded. Returns false on a version conflict.
 */
function update_property(int $id, int $version, array $d, int $staffId): bool
{
    return db_transaction(function (PDO $pdo) use ($id, $version, $d, $staffId) {
        $stmt = $pdo->prepare(
            'UPDATE properties SET category_id = ?, community_id = ?, title = ?, property_type = ?, location_detail = ?,
                description = ?, price = ?, currency = ?, bedrooms = ?, bathrooms = ?, size_value = ?, size_unit = ?,
                availability = ?, updated_by = ?, version = version + 1
              WHERE id = ? AND version = ?'
        );
        $stmt->execute([
            $d['category_id'], $d['community_id'], $d['title'], $d['property_type'], $d['location_detail'],
            $d['description'], $d['price'], $d['currency'], $d['bedrooms'], $d['bathrooms'],
            $d['size_value'], $d['size_unit'], $d['availability'], $staffId, $id, $version,
        ]);
        if ($stmt->rowCount() === 0) {
            return false;
        }
        replace_features($pdo, $id, $d['features']);
        // A published listing must stay valid; edits that break it are rolled back.
        $published = $pdo->prepare("SELECT publication_status FROM properties WHERE id = ?");
        $published->execute([$id]);
        if ($published->fetchColumn() === 'published') {
            $problems = publish_problems_for($pdo, $id);
            if ($problems) {
                throw new HttpError(422, 'This listing is published, so it must stay complete: ' . implode(' ', $problems));
            }
        }
        return true;
    });
}

function replace_features(PDO $pdo, int $propertyId, array $features): void
{
    $pdo->prepare('DELETE FROM property_features WHERE property_id = ?')->execute([$propertyId]);
    $insert = $pdo->prepare('INSERT INTO property_features (property_id, feature) VALUES (?, ?)');
    foreach ($features as $feature) {
        $insert->execute([$propertyId, $feature]);
    }
}

/** Reasons a listing cannot be published yet (empty array = ready). */
function publish_problems_for(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare(
        'SELECT p.*, c.name AS category, (SELECT COUNT(*) FROM property_images i WHERE i.property_id = p.id) AS image_count
           FROM properties p JOIN property_categories c ON c.id = p.category_id WHERE p.id = ?'
    );
    $stmt->execute([$id]);
    $p = $stmt->fetch();
    if (!$p) {
        return ['Listing not found.'];
    }
    $problems = [];
    foreach (['title' => 'a title', 'description' => 'a description', 'location_detail' => 'a location', 'property_type' => 'a property type'] as $field => $label) {
        if (trim((string) $p[$field]) === '') {
            $problems[] = "Add $label.";
        }
    }
    if (bccomp_simple((string) $p['price'], '0') <= 0) {
        $problems[] = 'Add a price.';
    }
    if ((int) $p['image_count'] < 1) {
        $problems[] = 'Upload at least one approved photo.';
    }
    if ($p['category'] === 'Land' && ($p['bedrooms'] !== null || $p['bathrooms'] !== null)) {
        $problems[] = 'Remove bedrooms/bathrooms from this land listing.';
    }
    return $problems;
}

/**
 * Change one listing state field (publication, availability, featured,
 * verification) with the same version check as the edit form.
 * Returns 'ok', 'conflict' or a list of publish problems.
 */
function change_property_state(int $id, int $version, string $action, int $staffId): string|array
{
    return db_transaction(function (PDO $pdo) use ($id, $version, $action, $staffId) {
        $lock = $pdo->prepare('SELECT version, publication_status, published_at FROM properties WHERE id = ? FOR UPDATE');
        $lock->execute([$id]);
        $row = $lock->fetch();
        if (!$row) {
            throw new HttpError(404);
        }
        if ((int) $row['version'] !== $version) {
            return 'conflict';
        }
        $set = match ($action) {
            'publish'    => "publication_status = 'published', published_at = COALESCE(published_at, UTC_TIMESTAMP())",
            'unpublish'  => "publication_status = 'draft'",
            'archive'    => "publication_status = 'archived', featured = 0",
            'feature'    => 'featured = 1',
            'unfeature'  => 'featured = 0',
            'available'  => "availability = 'available'",
            'reserved'   => "availability = 'reserved'",
            'sold'       => "availability = 'sold'",
            'verify'     => 'verified_at = UTC_TIMESTAMP(), verified_by = ' . (int) $staffId,
            'unverify'   => 'verified_at = NULL, verified_by = NULL',
            default      => throw new HttpError(400, 'Unknown action.'),
        };
        if ($action === 'publish') {
            $problems = publish_problems_for($pdo, $id);
            if ($problems) {
                return $problems;
            }
        }
        if ($action === 'feature' && $row['publication_status'] !== 'published') {
            return ['Only published listings can be featured.'];
        }
        $pdo->prepare("UPDATE properties SET $set, updated_by = ?, version = version + 1 WHERE id = ?")
            ->execute([$staffId, $id]);
        return 'ok';
    });
}

/** Staff listing table with optional status filter and search, paginated. */
function admin_property_list(array $get): array
{
    $status = isset($get['status']) && is_string($get['status']) && isset(PUBLICATION[$get['status']]) ? $get['status'] : '';
    $q = isset($get['q']) && is_string($get['q']) ? mb_substr(trim($get['q']), 0, 100) : '';
    $page = isset($get['page']) && is_string($get['page']) && ctype_digit($get['page']) ? max(1, (int) $get['page']) : 1;
    $where = ['1 = 1'];
    $params = [];
    if ($status !== '') {
        $where[] = 'p.publication_status = ?';
        $params[] = $status;
    }
    if ($q !== '') {
        $where[] = '(p.title LIKE ? OR m.name LIKE ?)';
        $like = '%' . like_escape($q) . '%';
        array_push($params, $like, $like);
    }
    $from = 'FROM properties p JOIN property_categories c ON c.id = p.category_id JOIN communities m ON m.id = p.community_id WHERE ' . implode(' AND ', $where);
    $total = (int) db_value("SELECT COUNT(*) $from", $params);
    $perPage = 20;
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;
    $items = db_all(
        "SELECT p.id, p.title, p.price, p.currency, p.availability, p.publication_status, p.featured, p.updated_at,
                c.name AS category, m.name AS community,
                (SELECT COUNT(*) FROM property_images i WHERE i.property_id = p.id) AS image_count
         $from ORDER BY p.updated_at DESC, p.id DESC LIMIT $perPage OFFSET $offset",
        $params
    );
    return compact('items', 'total', 'page', 'pages', 'status', 'q');
}
