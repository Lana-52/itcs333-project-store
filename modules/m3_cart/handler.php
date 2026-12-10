<?php
declare(strict_types=1);

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();

// Check authentication
if (empty($_SESSION['user_id'])) {
    send_error(401, 'AUTH_REQUIRED');
}

$userId = (int) $_SESSION['user_id'];
$pdo = db();

// Format cart item
function format_cart_item(array $row): array
{
    $qty = (int) $row['qty'];
    $price = (float) $row['price'];

    return [
        'id' => (int) $row['id'],
        'product_id' => (int) $row['product_id'],
        'qty' => $qty,
        'unit_price' => $price,
        'subtotal' => round($qty * $price, 2)
    ];
}

// Find a cart item belonging to the current user
function find_cart_item(PDO $pdo, int $id, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, c.qty, p.price
         FROM cart_items c
         JOIN products p ON c.product_id = p.id
         WHERE c.id = ? AND c.user_id = ?'
    );

    $stmt->execute([$id, $userId]);
    $item = $stmt->fetch();

    if (!$item) {
        send_error(404, 'NOT_FOUND');
    }

    return $item;
}

// GET: List cart items
if ($method === 'GET' && $rest === '') {
    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, c.qty, p.price
         FROM cart_items c
         JOIN products p ON c.product_id = p.id
         WHERE c.user_id = ?
         ORDER BY c.id'
    );

    $stmt->execute([$userId]);

    $items = [];
    $total = 0;

    foreach ($stmt->fetchAll() as $row) {
        $item = format_cart_item($row);
        $items[] = $item;
        $total += $item['subtotal'];
    }

    send_json(200, [
        'data' => $items,
        'total' => round($total, 2)
    ]);
}

// POST: Add a product
if ($method === 'POST' && $rest === '') {
    $body = json_body();

    $productId = param_id(
        isset($body['product_id'])
            ? (string) $body['product_id']
            : null
    );

    $qty = (int) ($body['qty'] ?? 0);

    if (!$productId) {
        send_error(422, 'VALIDATION', [
            'fields' => ['product_id' => 'required']
        ]);
    }

    if ($qty < 1) {
        send_error(422, 'VALIDATION', [
            'fields' => ['qty' => 'must be >= 1']
        ]);
    }

    $stmt = $pdo->prepare(
        'SELECT id, price FROM products WHERE id = ?'
    );
    $stmt->execute([$productId]);

    $product = $stmt->fetch();

    if (!$product) {
        send_error(404, 'PRODUCT_NOT_FOUND');
    }

    $id = db_insert_and_get_id($pdo, 'cart_items', [
        'user_id' => $userId,
        'product_id' => $productId,
        'qty' => $qty
    ]);

    $item = find_cart_item($pdo, $id, $userId);

    send_json(201, format_cart_item($item));
}

// PATCH: Update quantity
if ($method === 'PATCH' &&
    preg_match('#^/(\d+)$#', $rest, $matches)) {

    $id = (int) $matches[1];
    $body = json_body();
    $qty = (int) ($body['qty'] ?? 0);

    if ($qty < 1) {
        send_error(422, 'VALIDATION', [
            'fields' => ['qty' => 'must be >= 1']
        ]);
    }

    find_cart_item($pdo, $id, $userId);

    $stmt = $pdo->prepare(
        'UPDATE cart_items SET qty = ?
         WHERE id = ? AND user_id = ?'
    );

    $stmt->execute([$qty, $id, $userId]);

    $item = find_cart_item($pdo, $id, $userId);

    send_json(200, format_cart_item($item));
}

// DELETE: Remove cart item
if ($method === 'DELETE' &&
    preg_match('#^/(\d+)$#', $rest, $matches)) {

    $id = (int) $matches[1];

    $stmt = $pdo->prepare(
        'DELETE FROM cart_items
         WHERE id = ? AND user_id = ?'
    );

    $stmt->execute([$id, $userId]);

    if ($stmt->rowCount() === 0) {
        send_error(404, 'NOT_FOUND');
    }

    send_json(200, ['deleted' => true]);
}

send_error(404, 'NOT_FOUND');
