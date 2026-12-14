<?php
/*
 * SELHOMES — seller requests and buyer inquiries: public submission,
 * staff workflow (status changes, assignment, notes) and converting an
 * approved seller request into a draft listing.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with enquiry processing, assignment and database operations.
 * Human contribution (as reported): Defined buyer and seller workflows, enquiry requirements and intended business processes.
 */

declare(strict_types=1);

const SELLER_PROPERTY_TYPES = ['House', 'Apartment', 'Townhouse', 'Commercial', 'Land', 'Other'];
const SELLER_CONDITIONS = ['Brand New', 'Excellent Condition', 'Good Condition', 'Needs Renovation', 'Bare Land'];
const SELLER_TIMELINES = ['Immediately (Within 30 days)', '1–3 Months', '3–6 Months', 'Exploring Options / Market Valuation'];

/** Allowed status changes. Anything not listed here is refused. */
const SELLER_TRANSITIONS = [
    'new'       => ['reviewing', 'rejected', 'closed'],
    'reviewing' => ['contacted', 'approved', 'rejected', 'closed'],
    'contacted' => ['approved', 'rejected', 'closed'],
    'approved'  => ['closed'],
    'rejected'  => ['closed'],
    'closed'    => [],
];
const BUYER_TRANSITIONS = [
    'new'       => ['contacted', 'closed'],
    'contacted' => ['closed'],
    'closed'    => [],
];

const SELLER_FIELDS = [
    '_csrf', 'submission_key', 'website', 'full_name', 'phone', 'email', 'location', 'property_type',
    'bedrooms', 'bathrooms', 'size_value', 'size_unit', 'expected_price', 'currency', 'condition',
    'timeline', 'additional_info', 'privacy_ack', 'MAX_FILE_SIZE',
];
const BUYER_FIELDS = ['_csrf', 'submission_key', 'website', 'property_id', 'full_name', 'phone', 'email', 'message', 'privacy_ack'];

/**
 * A one-time key per rendered form. Stored in the session and in a unique
 * DB column so a refresh or double-click cannot create a second record.
 */
function issue_submission_key(): string
{
    $key = bin2hex(random_bytes(16));
    $keys = $_SESSION['submission_keys'] ?? [];
    $keys[] = $key;
    $_SESSION['submission_keys'] = array_slice($keys, -20);
    return $key;
}

function submission_key_is_ours(mixed $key): bool
{
    return is_string($key) && preg_match('/^[a-f0-9]{32}$/', $key) && in_array($key, $_SESSION['submission_keys'] ?? [], true);
}

function forget_submission_key(string $key): void
{
    $_SESSION['submission_keys'] = array_values(array_diff($_SESSION['submission_keys'] ?? [], [$key]));
}

/** Shared anti-abuse checks for both public forms. */
function guard_public_form(array $post, array $allowedFields, string $throttleBucket): void
{
    reject_unexpected_fields($post, $allowedFields);
    if (isset($post['website']) && $post['website'] !== '') {
        // Honeypot field is hidden from people; only bots fill it in.
        log_event('notice', 'Honeypot triggered', ['bucket' => $throttleBucket]);
        abort(400, 'Your request could not be processed.');
    }
    throttle_or_fail($throttleBucket, client_ip());
}

/**
 * Handle the "Sell your property" questionnaire.
 * Returns ['reference' => ...] on success or ['errors' => ..., 'values' => ...].
 */
function submit_seller_request(array $post): array
{
    guard_public_form($post, SELLER_FIELDS, 'seller_ip');
    $errors = [];
    $v = [];
    $v['full_name'] = input_text($post, 'full_name', 'Full name', MAX_NAME, true, $errors);
    $v['phone'] = input_phone($post, 'phone', $errors);
    $v['email'] = input_email($post, 'email', $errors);
    $v['location'] = input_text($post, 'location', 'Property location', MAX_LOCATION, true, $errors);
    $v['property_type'] = input_enum($post, 'property_type', 'property type', SELLER_PROPERTY_TYPES, true, $errors);
    $v['bedrooms'] = input_int($post, 'bedrooms', 'Bedrooms', 0, 50, false, $errors);
    $v['bathrooms'] = input_half_number($post, 'bathrooms', 'Bathrooms', 50, $errors);
    $v['size_value'] = input_decimal($post, 'size_value', 'Property size', false, $errors, '9999999999.99');
    $v['size_unit'] = input_enum($post, 'size_unit', 'size unit', array_keys(SIZE_UNITS), false, $errors);
    $v['expected_price'] = input_decimal($post, 'expected_price', 'Expected selling price', true, $errors);
    $v['currency'] = input_enum($post, 'currency', 'currency', CURRENCIES, true, $errors);
    $v['condition'] = input_enum($post, 'condition', 'property condition', SELLER_CONDITIONS, false, $errors);
    $v['timeline'] = input_enum($post, 'timeline', 'timeline', SELLER_TIMELINES, false, $errors);
    $v['additional_info'] = input_text($post, 'additional_info', 'Additional information', MAX_MESSAGE, false, $errors, true);

    if ($v['property_type'] === 'Land' && ($v['bedrooms'] !== null || $v['bathrooms'] !== null)) {
        $errors['bedrooms'] = 'Leave bedrooms and bathrooms empty for land.';
    }
    if (($v['size_value'] === null) !== ($v['size_unit'] === null) && !isset($errors['size_value'])) {
        $errors['size_unit'] = 'Give both the size and its unit, or leave both empty.';
    }
    if (!input_checkbox($post, 'privacy_ack')) {
        $errors['privacy_ack'] = 'Please confirm you have read the privacy notice.';
    }

    $files = uploaded_files('photos');
    $batchError = check_upload_batch($files);
    if ($batchError) {
        $errors['photos'] = $batchError;
    }
    if (!submission_key_is_ours($post['submission_key'] ?? null)) {
        $errors['form'] = 'This form has expired. Please submit it again.';
    }
    if ($errors) {
        return ['errors' => $errors, 'values' => $v];
    }

    // Store clean copies of every photo before touching the database.
    $stored = [];
    try {
        foreach ($files as $file) {
            $stored[] = store_image($file['tmp_name'], 'private');
        }
    } catch (RuntimeException $e) {
        foreach ($stored as $meta) {
            delete_image_files('private', $meta['key']);
        }
        $errors['photos'] = $e->getMessage();
        return ['errors' => $errors, 'values' => $v];
    }

    $key = $post['submission_key'];
    try {
        [$id, $reference] = db_transaction(function (PDO $pdo) use ($v, $stored, $key) {
            $reference = new_reference('SR');
            $pdo->prepare(
                'INSERT INTO seller_requests (reference, name, phone, email, location, property_type, bedrooms, bathrooms,
                    size_value, size_unit, expected_price, currency, property_condition, timeline, additional_info,
                    status, privacy_ack_at, submission_key)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'new\', UTC_TIMESTAMP(), ?)'
            )->execute([
                $reference, $v['full_name'], $v['phone'], $v['email'], $v['location'], $v['property_type'],
                $v['bedrooms'], $v['bathrooms'], $v['size_value'], $v['size_unit'], $v['expected_price'],
                $v['currency'], $v['condition'], $v['timeline'], $v['additional_info'] === '' ? null : $v['additional_info'], $key,
            ]);
            $id = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare(
                'INSERT INTO seller_images (seller_request_id, private_storage_key, mime, byte_size, width, height, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($stored as $i => $meta) {
                $insert->execute([$id, $meta['key'], $meta['mime'], $meta['bytes'], $meta['width'], $meta['height'], $i]);
            }
            queue_notification($pdo, 'seller_request_received', $id, null);
            return [$id, $reference];
        });
    } catch (PDOException $e) {
        foreach ($stored as $meta) {
            delete_image_files('private', $meta['key']);
        }
        if (is_duplicate_key($e) && str_contains($e->getMessage(), 'submission_key')) {
            // Same form submitted twice (refresh/double click): show the first result.
            $existing = db_one('SELECT id, reference FROM seller_requests WHERE submission_key = ?', [$key]);
            if ($existing) {
                return ['reference' => $existing['reference'], 'id' => (int) $existing['id'], 'duplicate' => true];
            }
        }
        throw $e;
    } catch (Throwable $e) {
        foreach ($stored as $meta) {
            delete_image_files('private', $meta['key']);
        }
        throw $e;
    }

    forget_submission_key($key);
    send_new_job_now('seller_request_id', $id);
    return ['reference' => $reference, 'id' => $id];
}

/** Buyer inquiry about one published listing. */
function submit_buyer_inquiry(array $post, array $property): array
{
    guard_public_form($post, BUYER_FIELDS, 'buyer_ip');
    $errors = [];
    $v = [];
    $v['full_name'] = input_text($post, 'full_name', 'Full name', MAX_NAME, true, $errors);
    $v['email'] = input_email($post, 'email', $errors);
    $v['phone'] = input_phone($post, 'phone', $errors);
    $v['message'] = input_text($post, 'message', 'Message', MAX_MESSAGE, false, $errors, true);
    if (!input_checkbox($post, 'privacy_ack')) {
        $errors['privacy_ack'] = 'Please confirm you have read the privacy notice.';
    }
    // The property ID in the form must match the page; title/price are never taken from the form.
    if ((string) ($post['property_id'] ?? '') !== (string) $property['id']) {
        $errors['form'] = 'This inquiry does not match the listing. Please refresh the page.';
    }
    if ($property['availability'] === 'sold') {
        $errors['form'] = 'This property has been sold and is no longer taking inquiries.';
    }
    if (!submission_key_is_ours($post['submission_key'] ?? null)) {
        $errors['form'] = 'This form has expired. Please submit it again.';
    }
    if ($errors) {
        return ['errors' => $errors, 'values' => $v];
    }

    $key = $post['submission_key'];
    try {
        [$id, $reference] = db_transaction(function (PDO $pdo) use ($v, $property, $key) {
            // Re-check publication inside the transaction.
            $check = $pdo->prepare("SELECT id FROM properties WHERE id = ? AND publication_status = 'published' AND availability <> 'sold' FOR UPDATE");
            $check->execute([$property['id']]);
            if (!$check->fetch()) {
                throw new HttpError(409, 'This listing is no longer available for inquiries.');
            }
            $reference = new_reference('BI');
            $pdo->prepare(
                "INSERT INTO buyer_inquiries (reference, property_id, name, phone, email, message, status, privacy_ack_at, submission_key)
                 VALUES (?, ?, ?, ?, ?, ?, 'new', UTC_TIMESTAMP(), ?)"
            )->execute([$reference, $property['id'], $v['full_name'], $v['phone'], $v['email'], $v['message'] === '' ? null : $v['message'], $key]);
            $id = (int) $pdo->lastInsertId();
            queue_notification($pdo, 'buyer_inquiry_received', null, $id);
            return [$id, $reference];
        });
    } catch (PDOException $e) {
        if (is_duplicate_key($e) && str_contains($e->getMessage(), 'submission_key')) {
            $existing = db_one('SELECT id, reference FROM buyer_inquiries WHERE submission_key = ?', [$key]);
            if ($existing) {
                return ['reference' => $existing['reference'], 'id' => (int) $existing['id'], 'duplicate' => true];
            }
        }
        throw $e;
    }
    forget_submission_key($key);
    send_new_job_now('buyer_inquiry_id', $id);
    return ['reference' => $reference, 'id' => $id];
}

/** Best-effort immediate send after commit. Failure is fine: cron retries it. */
function send_new_job_now(string $column, int $id): void
{
    try {
        $column = $column === 'seller_request_id' ? 'seller_request_id' : 'buyer_inquiry_id';
        $jobId = db_value("SELECT id FROM notification_jobs WHERE $column = ? ORDER BY id LIMIT 1", [$id]);
        if ($jobId) {
            process_notification((int) $jobId);
        }
    } catch (Throwable $e) {
        log_event('warning', 'Immediate notification attempt failed', ['error' => $e->getMessage()]);
    }
}

/* ===================== staff workflow ===================== */

function inquiry_table(string $type): string
{
    return match ($type) {
        'seller' => 'seller_requests',
        'buyer' => 'buyer_inquiries',
        default => throw new InvalidArgumentException('Unknown inquiry type'),
    };
}

function change_inquiry_status(string $type, int $id, string $newStatus, int $staffId): bool
{
    $table = inquiry_table($type);
    $transitions = $type === 'seller' ? SELLER_TRANSITIONS : BUYER_TRANSITIONS;
    $ok = db_transaction(function (PDO $pdo) use ($table, $transitions, $id, $newStatus) {
        $stmt = $pdo->prepare("SELECT status FROM $table WHERE id = ? FOR UPDATE");
        $stmt->execute([$id]);
        $current = $stmt->fetchColumn();
        if ($current === false) {
            throw new HttpError(404);
        }
        if (!in_array($newStatus, $transitions[$current] ?? [], true)) {
            return false;
        }
        $pdo->prepare("UPDATE $table SET status = ? WHERE id = ?")->execute([$newStatus, $id]);
        return true;
    });
    audit("{$type}_status:$newStatus", $table, $id, $ok ? 'success' : 'failure', $staffId);
    return $ok;
}

function assign_inquiry(string $type, int $id, ?int $assigneeId, int $staffId): bool
{
    $table = inquiry_table($type);
    if ($assigneeId !== null && !db_value("SELECT id FROM staff WHERE id = ? AND status = 'active'", [$assigneeId])) {
        return false;
    }
    $stmt = db_run("UPDATE $table SET assigned_staff_id = ? WHERE id = ?", [$assigneeId, $id]);
    audit("{$type}_assigned", $table, $id, 'success', $staffId);
    return $stmt->rowCount() >= 0;
}

function add_inquiry_note(string $type, int $id, string $note, int $staffId): void
{
    $column = $type === 'seller' ? 'seller_request_id' : 'buyer_inquiry_id';
    db_run("INSERT INTO inquiry_notes ($column, staff_id, note) VALUES (?, ?, ?)", [$id, $staffId, $note]);
    audit("{$type}_note_added", inquiry_table($type), $id, 'success', $staffId);
}

function inquiry_notes(string $type, int $id): array
{
    $column = $type === 'seller' ? 'seller_request_id' : 'buyer_inquiry_id';
    return db_all(
        "SELECT n.note, n.created_at, s.display_name FROM inquiry_notes n JOIN staff s ON s.id = n.staff_id
          WHERE n.$column = ? ORDER BY n.created_at DESC, n.id DESC",
        [$id]
    );
}

/** Paginated staff list with status filter and reference/name search. */
function inquiry_list(string $type, array $get): array
{
    $table = inquiry_table($type);
    $statuses = array_keys($type === 'seller' ? SELLER_TRANSITIONS : BUYER_TRANSITIONS);
    $status = isset($get['status']) && is_string($get['status']) && in_array($get['status'], $statuses, true) ? $get['status'] : '';
    $q = isset($get['q']) && is_string($get['q']) ? mb_substr(trim($get['q']), 0, 100) : '';
    $page = isset($get['page']) && is_string($get['page']) && ctype_digit($get['page']) ? max(1, (int) $get['page']) : 1;
    $where = ['1 = 1'];
    $params = [];
    if ($status !== '') {
        $where[] = 'r.status = ?';
        $params[] = $status;
    }
    if ($q !== '') {
        $where[] = '(r.reference LIKE ? OR r.name LIKE ?)';
        $like = '%' . like_escape($q) . '%';
        array_push($params, $like, $like);
    }
    $join = $type === 'buyer' ? 'JOIN properties p ON p.id = r.property_id' : '';
    $extra = $type === 'buyer' ? ', p.title AS property_title' : ', r.location, r.property_type';
    $from = "FROM $table r $join LEFT JOIN staff s ON s.id = r.assigned_staff_id WHERE " . implode(' AND ', $where);
    $total = (int) db_value("SELECT COUNT(*) $from", $params);
    $perPage = 20;
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;
    $items = db_all(
        "SELECT r.id, r.reference, r.name, r.status, r.created_at, s.display_name AS assignee $extra
         $from ORDER BY r.created_at DESC, r.id DESC LIMIT $perPage OFFSET $offset",
        $params
    );
    return compact('items', 'total', 'page', 'pages', 'status', 'q', 'statuses');
}

/**
 * Turn an approved seller request into ONE draft listing. Copies only
 * public property fields and the photos staff selected; never the seller's
 * name, phone or email. Nothing is published automatically.
 */
function convert_seller_request(int $requestId, int $communityId, array $imageIds, int $staffId): int|string
{
    $copiedKeys = [];
    try {
        return db_transaction(function (PDO $pdo) use ($requestId, $communityId, $imageIds, $staffId, &$copiedKeys) {
            $stmt = $pdo->prepare('SELECT * FROM seller_requests WHERE id = ? FOR UPDATE');
            $stmt->execute([$requestId]);
            $r = $stmt->fetch();
            if (!$r) {
                throw new HttpError(404);
            }
            if ($r['status'] !== 'approved') {
                return 'Only approved requests can become a listing.';
            }
            if ($r['converted_property_id'] !== null) {
                return 'This request already has a draft listing.';
            }
            if (!in_array($communityId, array_map('intval', array_column(communities(), 'id')), true)) {
                return 'Choose a valid community.';
            }
            $category = match ($r['property_type']) {
                'Land' => 'Land', 'Commercial' => 'Commercial', default => 'Residential',
            };
            $categoryId = (int) db_value('SELECT id FROM property_categories WHERE name = ?', [$category]);
            $isLand = $category === 'Land';
            $pdo->prepare(
                "INSERT INTO properties (category_id, community_id, title, property_type, location_detail, description, price,
                    currency, bedrooms, bathrooms, size_value, size_unit, availability, publication_status, featured, created_by, updated_by)
                 VALUES (?, ?, ?, ?, ?, '', ?, ?, ?, ?, ?, ?, 'available', 'draft', 0, ?, ?)"
            )->execute([
                $categoryId, $communityId, $r['property_type'] . ' in ' . mb_substr($r['location'], 0, 140), $r['property_type'],
                $r['location'], $r['expected_price'], $r['currency'], $isLand ? null : $r['bedrooms'],
                $isLand ? null : $r['bathrooms'], $r['size_value'], $r['size_unit'], $staffId, $staffId,
            ]);
            $propertyId = (int) $pdo->lastInsertId();

            $images = $pdo->prepare('SELECT id, private_storage_key, mime, byte_size, width, height FROM seller_images WHERE seller_request_id = ? ORDER BY sort_order');
            $images->execute([$requestId]);
            $insert = $pdo->prepare(
                'INSERT INTO property_images (property_id, storage_key, mime, byte_size, width, height, alt_text, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $order = 0;
            foreach ($images->fetchAll() as $img) {
                if (!in_array((int) $img['id'], $imageIds, true)) {
                    continue;
                }
                $meta = copy_private_to_listing($img['private_storage_key']);
                $copiedKeys[] = $meta['key'];
                $insert->execute([$propertyId, $meta['key'], $meta['mime'], $meta['bytes'], $meta['width'], $meta['height'], $r['property_type'] . ' photo ' . ($order + 1), $order]);
                $order++;
            }
            $pdo->prepare('UPDATE seller_requests SET converted_property_id = ? WHERE id = ?')->execute([$propertyId, $requestId]);
            audit('seller_converted_to_draft', 'properties', $propertyId, 'success', $staffId);
            return $propertyId;
        });
    } catch (Throwable $e) {
        foreach ($copiedKeys as $key) {
            delete_image_files('listing', $key);
        }
        throw $e;
    }
}

/**
 * Shared POST handler for the seller/buyer detail pages: status change,
 * assignment and private notes. Redirects after every action (PRG).
 */
function handle_inquiry_action(string $type, int $id, array $user, string $page): void
{
    csrf_verify();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    switch ($action) {
        case 'status':
            $status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
            $ok = change_inquiry_status($type, $id, $status, $user['id']);
            flash($ok ? 'success' : 'error', $ok ? 'Status changed to ' . $status . '.' : 'That status change is not allowed from the current status.');
            break;
        case 'assign':
            $raw = $_POST['assignee'] ?? '';
            $assignee = is_string($raw) && ctype_digit($raw) ? (int) $raw : null;
            $ok = assign_inquiry($type, $id, $assignee, $user['id']);
            flash($ok ? 'success' : 'error', $ok ? 'Assignment updated.' : 'Choose an active staff member.');
            break;
        case 'note':
            $errors = [];
            $note = input_text($_POST, 'note', 'Note', MAX_MESSAGE, true, $errors, true);
            if ($errors) {
                flash('error', reset($errors));
            } else {
                add_inquiry_note($type, $id, $note, $user['id']);
                flash('success', 'Note added.');
            }
            break;
        default:
            abort(400, 'Unknown action.');
    }
    redirect($page, ['id' => $id]);
}
