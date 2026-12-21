<?php
declare(strict_types=1);

/** Adatbázis-kapcsolat és lekérdezések (PDO, MariaDB). */
final class Data
{
    public static function connect(array $dbConfig): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $dbConfig['host'],
            $dbConfig['port'],
            $dbConfig['name']
        );
        return new PDO($dsn, $dbConfig['user'], $dbConfig['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    public static function machines(PDO $db): array
    {
        return $db->query(
            'SELECT m.*, p.name AS product_name, o.code AS order_code
             FROM machines m
             LEFT JOIN orders o ON o.id = m.current_order_id
             LEFT JOIN products p ON p.id = o.product_id
             ORDER BY m.name'
        )->fetchAll();
    }

    public static function products(PDO $db): array
    {
        return $db->query('SELECT * FROM products ORDER BY name')->fetchAll();
    }

    public static function orders(PDO $db): array
    {
        return $db->query(
            'SELECT o.*, p.name AS product_name, m.name AS machine_name
             FROM orders o
             JOIN products p ON p.id = o.product_id
             LEFT JOIN machines m ON m.id = o.machine_id
             ORDER BY o.due_date, o.id'
        )->fetchAll();
    }

    public static function alerts(PDO $db): array
    {
        return $db->query(
            'SELECT a.*, m.name AS machine_name
             FROM alerts a LEFT JOIN machines m ON m.id = a.machine_id
             ORDER BY a.created_at DESC LIMIT 5'
        )->fetchAll();
    }

    public static function oeeHistory(PDO $db): array
    {
        return $db->query(
            'SELECT day, oee FROM oee_history ORDER BY day'
        )->fetchAll();
    }

    public static function scrapPareto(PDO $db): array
    {
        return $db->query(
            'SELECT reason_key, qty FROM scrap_reasons ORDER BY qty DESC'
        )->fetchAll();
    }

    public static function createOrder(PDO $db, int $productId, int $qty, string $dueDate, string $priority): string
    {
        $code = 'R-' . date('Y') . '-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
        $stmt = $db->prepare(
            'INSERT INTO orders (code, product_id, qty, produced, status, priority, due_date)
             VALUES (:code, :product, :qty, 0, :status, :priority, :due)'
        );
        $stmt->execute([
            'code' => $code,
            'product' => $productId,
            'qty' => $qty,
            'status' => 'planned',
            'priority' => $priority,
            'due' => $dueDate,
        ]);
        return $code;
    }

    public static function tools(PDO $db): array
    {
        return $db->query(
            'SELECT t.*, p.name AS product_name, m.name AS machine_name
             FROM tools t
             LEFT JOIN products p ON p.id = t.product_id
             LEFT JOIN machines m ON m.id = t.machine_id
             ORDER BY t.code'
        )->fetchAll();
    }

    public static function updateTool(PDO $db, int $id, string $name, int $cavities, string $status, int $dueShots): ?string
    {
        $stmt = $db->prepare(
            'UPDATE tools SET name = :name, cavities = :cav, status = :status,
                    maintenance_due_shots = :due WHERE id = :id'
        );
        $stmt->execute(['name' => $name, 'cav' => $cavities, 'status' => $status, 'due' => $dueShots, 'id' => $id]);
        $stmt = $db->prepare('SELECT code FROM tools WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $code = $stmt->fetchColumn();
        return $code === false ? null : (string)$code;
    }

    public static function productsDetailed(PDO $db): array
    {
        return $db->query(
            "SELECT p.*, GROUP_CONCAT(t.code ORDER BY t.code SEPARATOR ', ') AS tool_code
             FROM products p LEFT JOIN tools t ON t.product_id = p.id AND t.status != 'retired'
             GROUP BY p.id ORDER BY p.code"
        )->fetchAll();
    }

    public static function createProduct(PDO $db, string $code, string $name, string $material, float $cycle, int $cavities, float $weight): void
    {
        $stmt = $db->prepare(
            'INSERT INTO products (code, name, material, cycle_time, cavities, weight_g)
             VALUES (:code, :name, :material, :cycle, :cav, :weight)'
        );
        $stmt->execute(['code' => $code, 'name' => $name, 'material' => $material,
                        'cycle' => $cycle, 'cav' => $cavities, 'weight' => $weight]);
    }

    public static function updateProduct(PDO $db, int $id, string $code, string $name, string $material, float $cycle, int $cavities, float $weight): void
    {
        $stmt = $db->prepare(
            'UPDATE products SET code = :code, name = :name, material = :material,
                    cycle_time = :cycle, cavities = :cav, weight_g = :weight WHERE id = :id'
        );
        $stmt->execute(['code' => $code, 'name' => $name, 'material' => $material,
                        'cycle' => $cycle, 'cav' => $cavities, 'weight' => $weight, 'id' => $id]);
    }

    public static function findUser(PDO $db, string $username): ?array
    {
        $stmt = $db->prepare('SELECT * FROM users WHERE username = :u');
        $stmt->execute(['u' => $username]);
        $user = $stmt->fetch();
        return $user ?: null;
    }
}
