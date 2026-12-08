<?php
declare(strict_types=1);

/**
 * M2 Catalog module handler (contract-compliant).
 * Read-only endpoints for products and categories.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo = db();

function m2_product_row(array $r): array
{
    return [
        'id' => (int) $r['id'],
        'category_id' => (int) $r['category_id'],
        'name' => (string) $r['name'],
        'price' => (float) $r['price'],
        'stock' => (int) $r['stock'],
    ];
}

switch (true) {
    case $method === 'GET' && $rest === '/products': {
        $sql = 'SELECT id, category_id, name, price, stock FROM products';
        $where = [];
        $params = [];

        if (isset($_GET['category_id']) && $_GET['category_id'] !== '') {
            if (!is_numeric($_GET['category_id'])) {
                send_json(200, ['data' => []]);
            }
            $where[] = 'category_id = ?';
            $params[] = (int) $_GET['category_id'];
        }

        if (isset($_GET['q']) && trim((string) $_GET['q']) !== '') {
            $where[] = 'LOWER(name) LIKE ?';
            $params[] = '%' . strtolower(trim((string) $_GET['q'])) . '%';
        }

        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY id';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $data = array_map('m2_product_row', $rows);
        send_json(200, ['data' => $data]);
    }

    case $method === 'GET' && preg_match('#^/products/(\d+)$#', $rest, $mm): {
        $stmt = $pdo->prepare('SELECT id, category_id, name, price, stock FROM products WHERE id = ?');
        $stmt->execute([(int) $mm[1]]);
        $row = $stmt->fetch();

        if (!$row) {
            send_error(404, 'NOT_FOUND');
        }

        send_json(200, m2_product_row($row));
    }

    case $method === 'GET' && $rest === '/categories': {
        $rows = $pdo->query('SELECT id, name FROM categories ORDER BY id')->fetchAll();
        $data = array_map(fn(array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
        ], $rows);

        send_json(200, ['data' => $data]);
    }

    default:
        send_error(404, 'NOT_FOUND');
}
