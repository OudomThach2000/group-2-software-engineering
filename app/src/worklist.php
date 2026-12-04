<?php
/**
 * FR14: the field worker's list of assigned issues, filtered and sorted  (UC4, FR13, FR14).
 *
 * Used by app/public/staff/issues.php and tested by tests/worklist_test.php. The filters
 * come from the address bar, so every value is checked against a fixed list before it
 * reaches the query; anything unknown falls back to "all" and to the default order.
 * The default order is the one the page used before: most urgent first, then the oldest
 * assignment (FR13).
 */
require_once __DIR__ . '/issues.php';

/** The statuses a worker still has to act on. */
const WORKLIST_STATUSES = ['Assigned', 'In-progress'];

/** The ways the list can be sorted: key => ORDER BY clause. */
const WORKLIST_SORTS = [
    'priority' => "CASE i.priority WHEN 'Urgent' THEN 1 WHEN 'High' THEN 2 WHEN 'Medium' THEN 3
                                   WHEN 'Low' THEN 4 ELSE 5 END, a.assigned_at, i.id",
    'oldest'   => 'a.assigned_at, i.id',
    'newest'   => 'a.assigned_at DESC, i.id DESC',
];

/** The labels shown in the sort menu. */
const WORKLIST_SORT_LABELS = [
    'priority' => 'Most urgent first',
    'oldest'   => 'Oldest assignment first',
    'newest'   => 'Newest assignment first',
];

/**
 * The filters as the page uses them: ['status' => ?string, 'priority' => ?string,
 * 'category_id' => ?int, 'sort' => string]. null means "all".
 */
function normalise_worklist_filters(array $query): array
{
    // ?status[]=x in the address bar gives a list, not text: treat it as not given.
    $text = fn(string $key): string => is_string($query[$key] ?? null) ? $query[$key] : '';
    $status   = $text('status');
    $priority = $text('priority');
    $category = $text('category_id');
    $sort     = $text('sort');

    return [
        'status'      => in_array($status, WORKLIST_STATUSES, true) ? $status : null,
        'priority'    => in_array($priority, PRIORITIES, true) ? $priority : null,
        'category_id' => ctype_digit($category) && (int)$category > 0 ? (int)$category : null,
        'sort'        => isset(WORKLIST_SORTS[$sort]) ? $sort : 'priority',
    ];
}

/**
 * The open issues whose latest assignment is to $userId, after the filters
 * (from normalise_worklist_filters()).
 */
function find_assigned_issues(PDO $pdo, int $userId, array $filters): array
{
    $where  = ['a.id = (SELECT MAX(a2.id) FROM assignments a2 WHERE a2.issue_id = i.id)',
               'a.assigned_to_user_id = ?',
               "i.status IN ('Assigned', 'In-progress')"];
    $params = [$userId];
    if (($filters['status'] ?? null) !== null) {
        $where[]  = 'i.status = ?';
        $params[] = $filters['status'];
    }
    if (($filters['priority'] ?? null) !== null) {
        $where[]  = 'i.priority = ?';
        $params[] = $filters['priority'];
    }
    if (($filters['category_id'] ?? null) !== null) {
        $where[]  = 'i.category_id = ?';
        $params[] = $filters['category_id'];
    }
    $order = WORKLIST_SORTS[$filters['sort'] ?? 'priority'] ?? WORKLIST_SORTS['priority'];

    $stmt = $pdo->prepare(
        "SELECT i.id, i.tracking_ref, c.name_en AS category, i.description, i.location_text,
                i.photo_path, i.priority, i.status, a.assigned_at, a.note AS instructions
           FROM issues i
           JOIN categories c ON c.id = i.category_id
           JOIN assignments a ON a.issue_id = i.id
          WHERE " . implode(' AND ', $where) . "
          ORDER BY $order"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}
