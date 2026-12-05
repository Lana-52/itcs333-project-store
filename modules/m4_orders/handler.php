<?php
declare(strict_types=1);

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo = db();

/**
 * Check that the user is logged in.
 */
function m4_require_user(): int
{
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }

    return (int) $_SESSION['user_id'];
}

/**
 * Get the items belonging to an order.
 */
function m4_get_order_items(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare(
        'SELECT product_id, qty, unit_price
         FROM order_items
         WHERE order_id = ?
         ORDER BY id'
    );

    $stmt->execute([$orderId]);

    $items = [];

    foreach ($stmt->fetchAll() as $row) {
        $items[] = [
            'product_id' => (int) $row['product_id'],
            'qty' => (int) $row['qty'],
            'unit_price' => (float) $row['unit_price']
        ];
    }

    return $items;
}

/**
 * Get one complete order.
 */
function m4_get_order(PDO $pdo, int $orderId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, user_id, total, created_at
         FROM orders
         WHERE id = ?'
    );

    $stmt->execute([$orderId]);

    $order = $stmt->fetch();

    if (!$order) {
        return null;
    }

    return [
        'id' => (int) $order['id'],
        'user_id' => (int) $order['user_id'],
        'total' => (float) $order['total'],
        'created_at' => $order['created_at'],
        'items' => m4_get_order_items($pdo, $orderId)
    ];
}

switch (true) {

    // CHECKOUT
    case $method === 'POST' && $rest === '': {

        $userId = m4_require_user();

        try {
            $pdo->beginTransaction();

            // Get the current user's cart.
            $stmt = $pdo->prepare(
                'SELECT c.product_id, c.qty, p.price, p.stock
                 FROM cart_items c
                 JOIN products p ON p.id = c.product_id
                 WHERE c.user_id = ?
                 ORDER BY c.id'
            );

            $stmt->execute([$userId]);
            $cart = $stmt->fetchAll();

            if (!$cart) {
                $pdo->rollBack();
                send_error(400, 'CART_EMPTY');
            }

            // Check stock and calculate the total.
            $total = 0.0;

            foreach ($cart as $item) {
                if ((int) $item['stock'] < (int) $item['qty']) {
                    $productId = (int) $item['product_id'];

                    $pdo->rollBack();

                    send_error(409, 'INSUFFICIENT_STOCK', [
                        'product_id' => $productId
                    ]);
                }

                $total += (float) $item['price'] * (int) $item['qty'];
            }

            $total = round($total, 2);
            $createdAt = date('c');

            // Create the order.
            $orderId = db_insert_and_get_id($pdo, 'orders', [
                'user_id' => $userId,
                'total' => $total,
                'created_at' => $createdAt
            ]);

            $items = [];

            foreach ($cart as $item) {

                $productId = (int) $item['product_id'];
                $qty = (int) $item['qty'];
                $price = (float) $item['price'];

                // Decrease stock only if enough stock remains.
                $update = $pdo->prepare(
                    'UPDATE products
                     SET stock = stock - ?
                     WHERE id = ? AND stock >= ?'
                );

                $update->execute([
                    $qty,
                    $productId,
                    $qty
                ]);

                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();

                    send_error(409, 'INSUFFICIENT_STOCK', [
                        'product_id' => $productId
                    ]);
                }

                // Save the purchased item.
                $pdo->prepare(
                    'INSERT INTO order_items
                     (order_id, product_id, qty, unit_price)
                     VALUES (?, ?, ?, ?)'
                )->execute([
                    $orderId,
                    $productId,
                    $qty,
                    $price
                ]);

                $items[] = [
                    'product_id' => $productId,
                    'qty' => $qty,
                    'unit_price' => $price
                ];
            }

            // Clear the user's cart.
            $delete = $pdo->prepare(
                'DELETE FROM cart_items WHERE user_id = ?'
            );

            $delete->execute([$userId]);

            $pdo->commit();

            send_json(201, [
                'id' => $orderId,
                'user_id' => $userId,
                'total' => $total,
                'created_at' => $createdAt,
                'items' => $items
            ]);

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    // ORDER HISTORY
    case $method === 'GET' && $rest === '': {

        $userId = m4_require_user();

        $stmt = $pdo->prepare(
            'SELECT id, total, created_at
             FROM orders
             WHERE user_id = ?
             ORDER BY id DESC'
        );

        $stmt->execute([$userId]);

        $orders = [];

        foreach ($stmt->fetchAll() as $row) {
            $orders[] = [
                'id' => (int) $row['id'],
                'total' => (float) $row['total'],
                'created_at' => $row['created_at']
            ];
        }

        send_json(200, ['data' => $orders]);
    }

    // ORDER DETAILS
    case $method === 'GET' && preg_match('#^/(\d+)$#', $rest, $matches): {

        $userId = m4_require_user();
        $orderId = (int) $matches[1];

        $order = m4_get_order($pdo, $orderId);

        if (!$order) {
            send_error(404, 'NOT_FOUND');
        }

        // Check whether the current user owns this order or is an admin.
        $stmt = $pdo->prepare(
            'SELECT is_admin FROM users WHERE id = ?'
        );

        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        $isAdmin = $user && (int) $user['is_admin'] === 1;
        $isOwner = $order['user_id'] === $userId;

        if (!$isOwner && !$isAdmin) {
            send_error(403, 'FORBIDDEN');
        }

        send_json(200, $order);
    }

    default:
        send_error(404, 'NOT_FOUND');
}

send_error(501, 'NOT_IMPLEMENTED', ['module' => 'm4_orders', 'rest' => $rest]);
