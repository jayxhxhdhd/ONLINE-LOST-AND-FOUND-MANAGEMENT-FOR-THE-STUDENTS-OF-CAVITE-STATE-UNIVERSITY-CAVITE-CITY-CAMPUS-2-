<?php
declare(strict_types=1);

/**
 * Local, privacy-aware assistant for the ONLINE LOST AND FOUND portal.
 *
 * The assistant intentionally runs locally so the panel does not need to
 * approve an external AI provider or expose portal data to a third party.
 */

function campus_chatbot_normalize(string $text): string
{
    $text = function_exists('mb_strtolower') ? mb_strtolower(trim($text), 'UTF-8') : strtolower(trim($text));
    $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
}

function campus_chatbot_has_any(string $normalizedText, array $terms): bool
{
    foreach ($terms as $term) {
        if (str_contains($normalizedText, $term)) {
            return true;
        }
    }
    return false;
}

function campus_chatbot_search_terms(string $message): array
{
    $normalized = campus_chatbot_normalize($message);
    $tokens = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $stopWords = [
        'a', 'an', 'and', 'ang', 'at', 'ba', 'by', 'can', 'do', 'for', 'from',
        'give', 'hanap', 'hanapin', 'how', 'i', 'is', 'it', 'item', 'items',
        'ko', 'lahat', 'list', 'lost', 'mga', 'my', 'na', 'nawala', 'nawalang',
        'nakita', 'ng', 'of', 'on', 'or', 'para', 'please', 'po', 'report',
        'reports', 'sa', 'saan', 'search', 'show', 'si', 'tell', 'the', 'this',
        'to', 'where', 'with', 'yung', 'ito', 'isang', 'may', 'status', 'claim',
        'claims', 'concern', 'concerns', 'paano', 'ano', 'your', 'you', 'akin',
    ];
    $terms = [];
    foreach ($tokens as $token) {
        $length = function_exists('mb_strlen') ? mb_strlen($token, 'UTF-8') : strlen($token);
        if ($length < 2 || in_array($token, $stopWords, true) || ctype_digit($token)) {
            continue;
        }
        $terms[$token] = true;
    }
    return array_slice(array_keys($terms), 0, 6);
}

function campus_chatbot_search_items(PDO $database, string $message, array $user, bool $listAll = false): array
{
    $normalized = campus_chatbot_normalize($message);
    $terms = campus_chatbot_search_terms($message);
    $isAdmin = ($user['role'] ?? '') === 'admin';
    $filters = [$isAdmin ? "i.status IN ('pending', 'published', 'resolved', 'rejected')" : "i.status = 'published'"];
    $parameters = [];

    $typeFilter = null;
    $mentionsLost = campus_chatbot_has_any($normalized, ['lost', 'nawala', 'nawalang', 'missing']);
    $mentionsFound = campus_chatbot_has_any($normalized, ['found', 'nakita', 'natagpuan']);
    if ($listAll && $mentionsLost && !$mentionsFound) {
        $typeFilter = 'lost';
    } elseif ($listAll && $mentionsFound && !$mentionsLost) {
        $typeFilter = 'found';
    } elseif ($mentionsFound && !$mentionsLost && $terms === []) {
        $typeFilter = 'found';
    }
    if ($typeFilter !== null) {
        $filters[] = 'i.item_type = :chatbot_type';
        $parameters['chatbot_type'] = $typeFilter;
    }

    foreach ($terms as $index => $term) {
        $parameter = 'chatbot_term_' . $index;
        $filters[] = "(LOWER(i.title) LIKE LOWER(:{$parameter}_title) OR LOWER(i.category) LIKE LOWER(:{$parameter}_category) OR LOWER(i.description) LIKE LOWER(:{$parameter}_description) OR LOWER(i.location) LIKE LOWER(:{$parameter}_location))";
        $like = '%' . $term . '%';
        $parameters[$parameter . '_title'] = $like;
        $parameters[$parameter . '_category'] = $like;
        $parameters[$parameter . '_description'] = $like;
        $parameters[$parameter . '_location'] = $like;
    }
    if (!$listAll && $terms === []) {
        return [];
    }

    $statement = $database->prepare(
        'SELECT i.id, i.item_type, i.title, i.category, i.description, i.location,
                i.incident_date, i.status, i.created_at
         FROM items i
         WHERE ' . implode(' AND ', $filters) . '
         ORDER BY CASE i.status WHEN \'published\' THEN 0 WHEN \'pending\' THEN 1 ELSE 2 END,
                  i.created_at DESC, i.id DESC
         LIMIT 8'
    );
    $statement->execute($parameters);

    $items = [];
    foreach ($statement->fetchAll() as $item) {
        $description = trim((string) ($item['description'] ?? ''));
        if (function_exists('mb_strlen') && mb_strlen($description, 'UTF-8') > 160) {
            $description = mb_substr($description, 0, 157, 'UTF-8') . '…';
        } elseif (strlen($description) > 160) {
            $description = substr($description, 0, 157) . '…';
        }
        $items[] = [
            'id' => (int) $item['id'],
            'item_type' => (string) $item['item_type'],
            'title' => (string) $item['title'],
            'category' => (string) $item['category'],
            'description' => $description,
            'location' => (string) $item['location'],
            'incident_date' => (string) $item['incident_date'],
            'status' => (string) $item['status'],
            'created_at' => (string) $item['created_at'],
        ];
    }
    return $items;
}

function campus_chatbot_context(PDO $database, array $user): array
{
    if (($user['role'] ?? '') === 'admin') {
        $summary = $database->query(
            "SELECT
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_reports,
                SUM(CASE WHEN item_type = 'lost' AND status IN ('published', 'resolved') THEN 1 ELSE 0 END) AS lost_reports,
                SUM(CASE WHEN item_type = 'found' AND status = 'published' THEN 1 ELSE 0 END) AS available_found,
                SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) AS resolved_items,
                (SELECT COUNT(*) FROM claims WHERE status IN ('pending', 'processing')) AS pending_claims
             FROM items"
        )->fetch() ?: [];
        return [
            'role' => 'admin',
            'summary' => [
                'pending_reports' => (int) ($summary['pending_reports'] ?? 0),
                'lost_reports' => (int) ($summary['lost_reports'] ?? 0),
                'available_found' => (int) ($summary['available_found'] ?? 0),
                'resolved_items' => (int) ($summary['resolved_items'] ?? 0),
                'pending_claims' => (int) ($summary['pending_claims'] ?? 0),
            ],
        ];
    }

    $reportsQuery = $database->prepare(
        'SELECT item_type, title, status, created_at
         FROM items WHERE reporter_id = :user_id
         ORDER BY created_at DESC, id DESC LIMIT 6'
    );
    $reportsQuery->execute(['user_id' => $user['id']]);
    $claimsQuery = $database->prepare(
        'SELECT c.status AS claim_status, i.title, i.item_type, c.created_at
         FROM claims c JOIN items i ON i.id = c.item_id
         WHERE c.claimant_id = :user_id
         ORDER BY c.created_at DESC, c.id DESC LIMIT 6'
    );
    $claimsQuery->execute(['user_id' => $user['id']]);

    $reports = [];
    foreach ($reportsQuery->fetchAll() as $report) {
        $reports[] = [
            'item_type' => (string) $report['item_type'],
            'title' => (string) $report['title'],
            'status' => (string) $report['status'],
            'created_at' => (string) $report['created_at'],
        ];
    }
    $claims = [];
    foreach ($claimsQuery->fetchAll() as $claim) {
        $claims[] = [
            'claim_status' => (string) $claim['claim_status'],
            'title' => (string) $claim['title'],
            'item_type' => (string) $claim['item_type'],
            'created_at' => (string) $claim['created_at'],
        ];
    }
    return ['role' => (string) ($user['role'] ?? 'student'), 'reports' => $reports, 'claims' => $claims];
}

function campus_chatbot_status_label(string $status): string
{
    return [
        'pending' => 'Waiting for admin review',
        'published' => 'Published',
        'resolved' => 'Resolved / returned',
        'rejected' => 'Not approved',
        'processing' => 'Ownership proof verified',
        'approved' => 'Approved',
        'ready_for_pickup' => 'Ready for pickup',
    ][$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function campus_chatbot_suggestions(array $suggestions): array
{
    return array_values(array_unique(array_slice($suggestions, 0, 4)));
}

function campus_chatbot_reply(string $message, ?array $user): array
{
    $message = trim($message);
    $normalized = campus_chatbot_normalize($message);
    if ($message === '') {
        return [
            'reply' => 'Type your question about a lost or found item, report, claim, or pickup.',
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['Find a lost item', 'Check my report status', 'How do I submit a claim?']),
            'source' => 'local',
        ];
    }

    $isSearch = campus_chatbot_has_any($normalized, [
        'hanap', 'hanapin', 'search', 'find', 'where', 'saan', 'nasaan', 'lost',
        'nawala', 'nawalang', 'missing', 'found', 'nakita', 'natagpuan', 'item',
    ]);
    $isListAll = campus_chatbot_has_any($normalized, ['all', 'lahat', 'listahan', 'list']) && $isSearch;
    $items = [];
    $context = [];
    $database = null;
    $searchTerms = campus_chatbot_search_terms($message);
    $isHowTo = campus_chatbot_has_any($normalized, [
        'how do i', 'how to', 'how can i', 'what should i', 'where do i',
        'steps', 'step by step', 'paano', 'paano ko', 'paano mag',
    ]);
    $isRegistrationQuestion = campus_chatbot_has_any($normalized, [
        'register', 'registration', 'sign up', 'signup', 'create an account',
        'create account', 'make an account', 'new account',
    ]);
    $isClaimQuestion = campus_chatbot_has_any($normalized, [
        'claim', 'ownership', 'ari', 'pagmamay ari', 'paano mag claim',
    ]);
    $isReportQuestion = campus_chatbot_has_any($normalized, [
        'report', 'submit', 'magsumbong', 'mag report', 'nawala',
    ]);
    $isPickupQuestion = campus_chatbot_has_any($normalized, [
        'pickup', 'pick up', 'kuha', 'kunin', 'ready',
    ]);
    $isFindQuestion = campus_chatbot_has_any($normalized, [
        'find', 'search', 'where', 'saan', 'nasaan', 'lost', 'found', 'browse',
    ]);
    $isHowToQuestion = $isHowTo && (
        $isRegistrationQuestion || $isClaimQuestion || $isReportQuestion
        || $isPickupQuestion || $isFindQuestion
    );
    $needsStatus = campus_chatbot_has_any($normalized, ['status', 'update', 'progress', 'report ko', 'claim ko', 'aking report', 'aking claim', 'application']);
    if ($user !== null && $isSearch && !$isHowToQuestion && ($isListAll || $searchTerms !== [] || !$needsStatus)) {
        $database = campus_db();
        $items = campus_chatbot_search_items($database, $message, $user, $isListAll || $searchTerms === []);
        if ($items === []) {
            return [
                'reply' => 'I could not find a matching published item. Try a specific detail such as the color, brand, category, or location.',
                'items' => [],
                'suggestions' => campus_chatbot_suggestions(['Show all found items', 'How do I report a lost item?', 'Check my report status']),
                'source' => 'local',
            ];
        }
        return [
            'reply' => $searchTerms === []
                ? 'Here are the latest available reports. Tell me the color, brand, category, or location to narrow the results.'
                : (count($items) === 1
                ? 'I found one matching report. Open the item to view its details and submit a claim if it belongs to you.'
                : 'I found ' . count($items) . ' matching reports. Select an item to view its details; use the claim form if it belongs to you.'),
            'items' => $items,
            'suggestions' => campus_chatbot_suggestions(['Check my claim status', 'How do I submit a report?', 'Show more found items']),
            'source' => 'local',
        ];
    }

    $isAdmin = $user !== null && ($user['role'] ?? '') === 'admin';
    if ($user !== null && ($needsStatus || ($isAdmin && campus_chatbot_has_any($normalized, ['summary', 'pending', 'dashboard', 'overview'])))) {
        $database = $database instanceof PDO ? $database : campus_db();
        $context = campus_chatbot_context($database, $user);
        if ($isAdmin) {
            $summary = $context['summary'];
            return [
                'reply' => 'Admin summary: ' . $summary['pending_reports'] . ' pending reports, '
                    . $summary['pending_claims'] . ' claims for review, '
                    . $summary['available_found'] . ' published found items, and '
                    . $summary['resolved_items'] . ' resolved items. Open the dashboard or Claims page for the full records.',
                'items' => [],
                'suggestions' => campus_chatbot_suggestions(['Show pending claims', 'Show all found items', 'How do I review a report?']),
                'source' => 'local',
            ];
        }
        $reportCount = count($context['reports']);
        $claimCount = count($context['claims']);
        $lines = [];
        foreach (array_slice($context['reports'], 0, 3) as $report) {
            $lines[] = ucfirst($report['item_type']) . ' “' . $report['title'] . '”: ' . campus_chatbot_status_label($report['status']) . '.';
        }
        foreach (array_slice($context['claims'], 0, 3) as $claim) {
            $lines[] = 'Claim for “' . $claim['title'] . '”: ' . campus_chatbot_status_label($claim['claim_status']) . '.';
        }
        $reply = "To check your status, open My reports & claims. Your latest status is {$reportCount} report(s) and {$claimCount} claim(s).";
        if ($lines !== []) {
            $reply .= ' ' . implode(' ', $lines);
        } else {
            $reply .= ' There are no reports or claims saved to your account yet.';
        }
        return [
            'reply' => $reply,
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['Find a found item', 'How do I submit a claim?', 'How do I report an item?']),
            'source' => 'local',
        ];
    }

    if ($needsStatus) {
        return [
            'reply' => "To check your report or claim status:\n1. Log in to your account.\n2. Open My reports & claims.\n3. Select a report or claim to read its latest status and updates.\n\nIf you do not have an account yet, choose Create an account first.",
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['How do I register?', 'How do I report an item?', 'How do I submit a claim?']),
            'source' => 'local',
        ];
    }

    if ($isRegistrationQuestion) {
        return [
            'reply' => "To create an account:\n1. Select Create an account.\n2. Choose your account type and enter your name, student or staff ID, program, and CvSU email.\n3. Create exactly an 8-character password with a letter, number, and symbol.\n4. Submit the registration form.\n5. Enter the 6-digit verification code sent to your CvSU email.\n6. Return to the login page and sign in.",
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['How do I report an item?', 'How do I submit a claim?', 'How do I reset my password?']),
            'source' => 'local',
        ];
    }

    if ($user !== null && $isAdmin && campus_chatbot_has_any($normalized, ['review', 'approve', 'reject'])) {
        return [
            'reply' => "To review an item report:\n1. Open the admin dashboard or Browse lost and found.\n2. Select the pending report.\n3. Check the item details, location, date, and photo.\n4. Approve the report if the information is complete, or reject it with the appropriate reason.\n5. Use the Claims page to review ownership claims separately.",
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['Show pending claims', 'Show all found items', 'How do I check my status?']),
            'source' => 'local',
        ];
    }

    if ($isHowTo && $isFindQuestion) {
        return [
            'reply' => "To find a lost or found item:\n1. Log in to your account.\n2. Open Browse lost and found.\n3. Search using the item name, category, or location.\n4. Choose Found items or Lost items when you need to narrow the results.\n5. Open a matching report to view its details.\n6. If the item belongs to you, select Claim this item and complete the claim form.",
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['Show all found items', 'How do I submit a claim?', 'Check my report status']),
            'source' => 'local',
        ];
    }

    if ($isClaimQuestion) {
        return [
            'reply' => "To submit a claim:\n1. Log in to your account.\n2. Open Browse lost and found.\n3. Select the matching found item and review its details.\n4. Click Claim this item.\n5. Provide the ownership details or proof requested by the form.\n6. Submit the claim, then open My reports & claims to track updates.\n\nThe School Admin reviews the claim. Never share your password in the chat.",
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['Check my claim status', 'Show found items', 'What if my claim is rejected?']),
            'source' => 'local',
        ];
    }

    if ($isReportQuestion) {
        return [
            'reply' => "To report a lost or found item:\n1. Log in to your account.\n2. Open Report Items.\n3. Select Lost or Found.\n4. Enter a clear title, category, description, location, and date.\n5. Add an optional photo if it helps identify the item.\n6. Submit the report.\n\nThe School Admin reviews the report before it becomes visible to other users.",
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['Find a lost item', 'Check my report status', 'How do I submit a claim?']),
            'source' => 'local',
        ];
    }

    if ($isPickupQuestion) {
        return [
            'reply' => "To collect a claimed item:\n1. Open My reports & claims.\n2. Open the claim and check its status.\n3. Wait until the status is Ready for Pickup.\n4. Follow the School Admin's instructions for the pickup schedule and location.\n5. Bring any identification or proof requested by the School Admin.\n\nDo not share your password or private ownership proof in the chat.",
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['Check my claim status', 'How do I submit a claim?', 'Contact the School Admin']),
            'source' => 'local',
        ];
    }

    if (campus_chatbot_has_any($normalized, ['privacy', 'private', 'safe', 'security', 'concern', 'problema', 'help'])) {
        return [
            'reply' => 'Ownership proof and claim details are private and available only to the claimant and an authorized School Admin. For account, email verification, or urgent concerns, use the Help & campus guidelines link or contact the School Admin.',
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['How do I report an item?', 'How do I submit a claim?', 'Check my report status']),
            'source' => 'local',
        ];
    }

    if ($user === null) {
        return [
            'reply' => 'I can answer general ONLINE LOST AND FOUND questions. Please log in to search published lost and found items or view the status of your own reports and claims.',
            'items' => [],
            'suggestions' => campus_chatbot_suggestions(['How do I register?', 'How do I report an item?', 'How do I submit a claim?']),
            'source' => 'local',
        ];
    }

    return [
        'reply' => 'I did not understand the question yet. You can ask how to report an item, find a lost or found item, submit a claim, check a status, or arrange pickup.',
        'items' => [],
        'suggestions' => campus_chatbot_suggestions(['Find a lost item', 'Check my report status', 'How do I report an item?', 'How do I submit a claim?']),
        'source' => 'local',
    ];
}
