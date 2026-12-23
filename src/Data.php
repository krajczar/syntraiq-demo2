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

    /** Alapból csak aktív elemek; a kezelő oldalak kérhetik az inaktívakat is. */
    public static function machines(PDO $db, bool $includeInactive = false): array
    {
        $where = $includeInactive ? '' : 'WHERE m.active = 1';
        return $db->query(
            "SELECT m.*, p.name AS product_name, p.cycle_time AS nominal_cycle_time, o.code AS order_code
             FROM machines m
             LEFT JOIN orders o ON o.id = m.current_order_id
             LEFT JOIN products p ON p.id = o.product_id
             $where
             ORDER BY m.active DESC, m.name"
        )->fetchAll();
    }

    /**
     * Gépi API-token generálása/rotálása a felületről (az 1.0 mintájára).
     * A nyers token csak a visszatérési értékben szerepel (egyszeri
     * megjelenítésre); adatbázisba kizárólag a SHA-256 hash kerül,
     * fájlba nem írjuk. Null, ha nincs ilyen gép.
     * @return array{name:string, token:string}|null
     */
    public static function rotateMachineToken(PDO $db, int $machineId): ?array
    {
        $stmt = $db->prepare('SELECT name, active FROM machines WHERE id = :id');
        $stmt->execute(['id' => $machineId]);
        $row = $stmt->fetch();
        if (!$row || !(int)$row['active']) {
            return null; // inaktív géphez nem adunk tokent
        }
        $name = $row['name'];
        $token = bin2hex(random_bytes(32));
        $db->prepare('UPDATE machines SET api_token_hash = :h WHERE id = :id')
            ->execute(['h' => hash('sha256', $token), 'id' => $machineId]);
        return ['name' => (string)$name, 'token' => $token];
    }

    /** Új gép felvétele; a név egyedi (DB UNIQUE). Visszaadja az új id-t. */
    public static function createMachine(PDO $db, string $name, string $manufacturer, string $model, string $serial, string $status): int
    {
        $stmt = $db->prepare(
            'INSERT INTO machines (name, manufacturer, model, serial_number, status)
             VALUES (:name, :manufacturer, :model, :serial, :status)'
        );
        $stmt->execute(['name' => $name, 'manufacturer' => $manufacturer, 'model' => $model,
                        'serial' => $serial, 'status' => $status]);
        return (int)$db->lastInsertId();
    }

    public static function updateMachine(PDO $db, int $id, string $name, string $manufacturer, string $model, string $serial, string $status): ?string
    {
        $stmt = $db->prepare(
            'UPDATE machines SET name = :name, manufacturer = :manufacturer, model = :model,
                    serial_number = :serial, status = :status WHERE id = :id'
        );
        $stmt->execute(['name' => $name, 'manufacturer' => $manufacturer, 'model' => $model,
                        'serial' => $serial, 'status' => $status, 'id' => $id]);
        $stmt = $db->prepare('SELECT name FROM machines WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $found = $stmt->fetchColumn();
        return $found === false ? null : (string)$found;
    }

    public static function products(PDO $db, bool $includeInactive = false): array
    {
        $where = $includeInactive ? '' : 'WHERE active = 1';
        return $db->query("SELECT * FROM products $where ORDER BY active DESC, name")->fetchAll();
    }

    public static function orders(PDO $db): array
    {
        return $db->query(
            'SELECT o.*, p.name AS product_name, p.cycle_time AS nominal_cycle_time,
                    p.cavities AS product_cavities, m.name AS machine_name,
                    m.status AS machine_status, m.cycle_time AS machine_cycle_time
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
             WHERE a.machine_id IS NULL OR m.active = 1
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
        $stmt = $db->prepare(
            'INSERT INTO orders (code, product_id, qty, produced, status, priority, due_date)
             VALUES (:code, :product, :qty, 0, :status, :priority, :due)'
        );
        // A véletlen kód ütközhet meglévő rendeléssel: ütközésnél újrapróbáljuk.
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = 'R-' . date('Y') . '-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
            try {
                $stmt->execute([
                    'code' => $code,
                    'product' => $productId,
                    'qty' => $qty,
                    'status' => 'planned',
                    'priority' => $priority,
                    'due' => $dueDate,
                ]);
                return $code;
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? null) !== 1062) {
                    throw $e;
                }
            }
        }
        throw new RuntimeException('Nem sikerült egyedi rendeléskódot generálni.');
    }

    /** Rendelés géphez rendelése és állapotváltása; a gép aktuális rendelését is szinkronizálja. */
    public static function updateOrderAssignment(PDO $db, int $id, ?int $machineId, string $status): ?string
    {
        $stmt = $db->prepare('SELECT code, machine_id FROM orders WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }
        if ($machineId !== null) {
            $stmt = $db->prepare('SELECT active FROM machines WHERE id = :id');
            $stmt->execute(['id' => $machineId]);
            if (!(int)$stmt->fetchColumn()) {
                return null; // inaktív géphez nem rendelünk rendelést
            }
        }
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE orders SET machine_id = :machine, status = :status WHERE id = :id')
                ->execute(['machine' => $machineId, 'status' => $status, 'id' => $id]);
            // A régi gépről lekerül, az új gépen ez lesz az aktuális rendelés.
            $db->prepare('UPDATE machines SET current_order_id = NULL WHERE current_order_id = :id')
                ->execute(['id' => $id]);
            if ($machineId !== null && $status !== 'done' && $status !== 'cancelled') {
                $db->prepare('UPDATE machines SET current_order_id = :id WHERE id = :machine')
                    ->execute(['id' => $id, 'machine' => $machineId]);
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return (string)$order['code'];
    }

    public static function tools(PDO $db, bool $includeInactive = false): array
    {
        $where = $includeInactive ? '' : 'WHERE t.active = 1';
        return $db->query(
            "SELECT t.*, p.name AS product_name, m.name AS machine_name, m.shots_today AS machine_shots_today
             FROM tools t
             LEFT JOIN products p ON p.id = t.product_id
             LEFT JOIN machines m ON m.id = t.machine_id
             $where
             ORDER BY t.active DESC, t.code"
        )->fetchAll();
    }

    /** Új szerszám felvétele; a kód egyedi (DB UNIQUE). */
    public static function createTool(PDO $db, string $code, string $name, ?int $productId, ?int $machineId, int $cavities, string $status, int $dueShots): void
    {
        $stmt = $db->prepare(
            'INSERT INTO tools (code, name, product_id, machine_id, cavities, status, maintenance_due_shots)
             VALUES (:code, :name, :product, :machine, :cav, :status, :due)'
        );
        $stmt->execute(['code' => $code, 'name' => $name, 'product' => $productId, 'machine' => $machineId,
                        'cav' => $cavities, 'status' => $status, 'due' => $dueShots]);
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

    public static function productsDetailed(PDO $db, bool $includeInactive = false): array
    {
        $where = $includeInactive ? '' : 'WHERE p.active = 1';
        return $db->query(
            "SELECT p.*, GROUP_CONCAT(t.code ORDER BY t.code SEPARATOR ', ') AS tool_code
             FROM products p LEFT JOIN tools t ON t.product_id = p.id AND t.status != 'retired' AND t.active = 1
             $where
             GROUP BY p.id ORDER BY p.active DESC, p.code"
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

    public static function productionFloor(PDO $db): array
    {
        return $db->query(
            'SELECT m.*, o.code AS order_code, o.qty AS order_qty, o.produced AS order_produced,
                    p.name AS product_name, t.code AS tool_code
             FROM machines m
             LEFT JOIN orders o ON o.id = m.current_order_id
             LEFT JOIN products p ON p.id = o.product_id
             LEFT JOIN tools t ON t.machine_id = m.id AND t.status = \'in_machine\' AND t.active = 1
             WHERE m.active = 1
             ORDER BY m.name'
        )->fetchAll();
    }

    public static function recordProduction(PDO $db, int $orderId, int $good, int $scrap, string $reason): string
    {
        $stmt = $db->prepare(
            'INSERT INTO production_entries (order_id, good, scrap, reason) VALUES (:o, :g, :s, :r)'
        );
        $stmt->execute(['o' => $orderId, 'g' => $good, 's' => $scrap, 'r' => $reason]);
        $stmt = $db->prepare(
            "UPDATE orders SET produced = LEAST(qty, produced + :g),
                    status = IF(produced + :g >= qty, 'done', 'in_progress') WHERE id = :id"
        );
        $stmt->execute(['g' => $good, 'id' => $orderId]);
        if ($scrap > 0) {
            $stmt = $db->prepare(
                'INSERT INTO scrap_reasons (reason_key, qty) VALUES (:k, :q)
                 ON DUPLICATE KEY UPDATE qty = qty + :q'
            );
            $stmt->execute(['k' => 'common.scrap.reason.' . $reason, 'q' => $scrap]);
        }
        $stmt = $db->prepare('SELECT code FROM orders WHERE id = :id');
        $stmt->execute(['id' => $orderId]);
        return (string)$stmt->fetchColumn();
    }

    public static function recentProduction(PDO $db): array
    {
        return $db->query(
            'SELECT e.*, o.code AS order_code FROM production_entries e
             JOIN orders o ON o.id = e.order_id
             ORDER BY e.created_at DESC, e.id DESC LIMIT 10'
        )->fetchAll();
    }

    public static function measurements(PDO $db): array
    {
        return $db->query(
            'SELECT m.*, p.name AS product_name FROM measurements m
             JOIN products p ON p.id = m.product_id
             ORDER BY m.measured_at DESC'
        )->fetchAll();
    }

    /** Mérés rögzítése; az eredményt a tűrésmező alapján számoljuk. */
    public static function createMeasurement(PDO $db, int $productId, string $characteristic, float $nominal, float $tolerance, float $measured): string
    {
        $result = abs($measured - $nominal) <= $tolerance ? 'pass' : 'fail';
        $stmt = $db->prepare(
            'INSERT INTO measurements (product_id, characteristic, nominal, tolerance, measured, result, measured_at)
             VALUES (:product, :char, :nominal, :tol, :measured, :result, NOW())'
        );
        $stmt->execute(['product' => $productId, 'char' => $characteristic, 'nominal' => $nominal,
                        'tol' => $tolerance, 'measured' => $measured, 'result' => $result]);
        return $result;
    }

    public static function capaTickets(PDO $db): array
    {
        return $db->query(
            'SELECT c.*, p.name AS product_name FROM capa_tickets c
             LEFT JOIN products p ON p.id = c.product_id
             ORDER BY FIELD(c.status, \'open\', \'investigating\', \'closed\'), c.due_date'
        )->fetchAll();
    }

    public static function createCapa(PDO $db, string $title, ?int $productId, string $severity, string $owner, ?string $due): string
    {
        $code = 'CAPA-' . date('Y') . '-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
        $stmt = $db->prepare(
            'INSERT INTO capa_tickets (code, title, product_id, severity, owner, due_date, status)
             VALUES (:code, :title, :product, :severity, :owner, :due, :status)'
        );
        $stmt->execute(['code' => $code, 'title' => $title, 'product' => $productId,
                        'severity' => $severity, 'owner' => $owner, 'due' => $due, 'status' => 'open']);
        return $code;
    }

    public static function updateCapaStatus(PDO $db, int $id, string $status): ?string
    {
        $db->prepare('UPDATE capa_tickets SET status = :s WHERE id = :id')
            ->execute(['s' => $status, 'id' => $id]);
        $stmt = $db->prepare('SELECT code FROM capa_tickets WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $code = $stmt->fetchColumn();
        return $code === false ? null : (string)$code;
    }

    public static function maintenanceTasks(PDO $db): array
    {
        return $db->query(
            'SELECT t.*, m.name AS machine_name, tl.code AS tool_code
             FROM maintenance_tasks t
             LEFT JOIN machines m ON m.id = t.machine_id
             LEFT JOIN tools tl ON tl.id = t.tool_id
             ORDER BY FIELD(t.status, \'in_progress\', \'planned\', \'done\'), t.due_date'
        )->fetchAll();
    }

    public static function createMaintenanceTask(PDO $db, string $title, ?int $machineId, string $type, ?string $due, string $assignee): string
    {
        $code = 'K-' . date('Y') . '-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
        $stmt = $db->prepare(
            'INSERT INTO maintenance_tasks (code, title, machine_id, type, due_date, assignee, status)
             VALUES (:code, :title, :machine, :type, :due, :assignee, :status)'
        );
        $stmt->execute(['code' => $code, 'title' => $title, 'machine' => $machineId, 'type' => $type,
                        'due' => $due, 'assignee' => $assignee, 'status' => 'planned']);
        return $code;
    }

    public static function updateMaintenanceStatus(PDO $db, int $id, string $status): string
    {
        $stmt = $db->prepare('UPDATE maintenance_tasks SET status = :s WHERE id = :id');
        $stmt->execute(['s' => $status, 'id' => $id]);
        $stmt = $db->prepare('SELECT code FROM maintenance_tasks WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return (string)$stmt->fetchColumn();
    }

    public static function machineOee(PDO $db): array
    {
        return $db->query(
            'SELECT m.name, m.status, m.shots_today,
                    AVG(h.availability) AS availability,
                    AVG(h.performance) AS performance,
                    AVG(h.quality) AS quality,
                    AVG(h.oee) AS oee
             FROM machines m JOIN machine_oee_history h ON h.machine_id = m.id
             WHERE m.active = 1
             GROUP BY m.id ORDER BY oee DESC'
        )->fetchAll();
    }

    public static function downtimeReasons(PDO $db): array
    {
        return $db->query(
            'SELECT reason_key, minutes FROM downtime_reasons ORDER BY minutes DESC'
        )->fetchAll();
    }

    public static function users(PDO $db, bool $includeInactive = false): array
    {
        $where = $includeInactive ? '' : 'WHERE active = 1';
        return $db->query(
            "SELECT id, username, display_name, role, language, active, must_change_password FROM users $where
             ORDER BY active DESC, username"
        )->fetchAll();
    }

    public static function createUser(PDO $db, string $username, string $name, string $role, string $language, string $password): void
    {
        $stmt = $db->prepare(
            'INSERT INTO users (username, display_name, role, language, password_hash)
             VALUES (:u, :n, :r, :l, :p)'
        );
        $stmt->execute(['u' => $username, 'n' => $name, 'r' => $role, 'l' => $language,
                        'p' => password_hash($password, PASSWORD_DEFAULT)]);
    }

    public static function updateUser(PDO $db, int $id, string $username, string $name, string $role, string $language, string $password): void
    {
        if ($password !== '') {
            $stmt = $db->prepare(
                'UPDATE users SET username = :u, display_name = :n, role = :r, language = :l,
                        password_hash = :p WHERE id = :id'
            );
            $stmt->execute(['u' => $username, 'n' => $name, 'r' => $role, 'l' => $language,
                            'p' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id]);
        } else {
            $stmt = $db->prepare(
                'UPDATE users SET username = :u, display_name = :n, role = :r, language = :l WHERE id = :id'
            );
            $stmt->execute(['u' => $username, 'n' => $name, 'r' => $role, 'l' => $language, 'id' => $id]);
        }
    }

    public static function setting(PDO $db, string $key, string $default): string
    {
        $stmt = $db->prepare('SELECT setting_value FROM settings WHERE setting_key = :k');
        $stmt->execute(['k' => $key]);
        $value = $stmt->fetchColumn();
        return $value === false ? $default : (string)$value;
    }

    public static function saveSetting(PDO $db, string $key, string $value): void
    {
        $stmt = $db->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE setting_value = :v'
        );
        $stmt->execute(['k' => $key, 'v' => $value]);
    }

    // --- ERP ---

    public static function partners(PDO $db, bool $includeInactive = false): array
    {
        $where = $includeInactive ? '' : 'WHERE active = 1';
        return $db->query("SELECT * FROM partners $where ORDER BY active DESC, type, name")->fetchAll();
    }

    public static function createPartner(PDO $db, string $code, string $name, string $type, string $contact, string $email, string $phone, string $city, int $terms): void
    {
        $stmt = $db->prepare(
            'INSERT INTO partners (code, name, type, contact, email, phone, city, payment_terms)
             VALUES (:code, :name, :type, :contact, :email, :phone, :city, :terms)'
        );
        $stmt->execute(['code' => $code, 'name' => $name, 'type' => $type, 'contact' => $contact,
                        'email' => $email, 'phone' => $phone, 'city' => $city, 'terms' => $terms]);
    }

    public static function updatePartner(PDO $db, int $id, string $code, string $name, string $type, string $contact, string $email, string $phone, string $city, int $terms): void
    {
        $stmt = $db->prepare(
            'UPDATE partners SET code = :code, name = :name, type = :type, contact = :contact,
                    email = :email, phone = :phone, city = :city, payment_terms = :terms WHERE id = :id'
        );
        $stmt->execute(['code' => $code, 'name' => $name, 'type' => $type, 'contact' => $contact,
                        'email' => $email, 'phone' => $phone, 'city' => $city, 'terms' => $terms, 'id' => $id]);
    }

    public static function warehouses(PDO $db, bool $includeInactive = false): array
    {
        $where = $includeInactive ? '' : 'WHERE w.active = 1';
        return $db->query(
            "SELECT w.*,
                    COUNT(DISTINCT s.item_id) AS item_count,
                    COALESCE(SUM(s.qty * i.unit_price), 0) AS stock_value
             FROM warehouses w
             LEFT JOIN stock s ON s.warehouse_id = w.id
             LEFT JOIN items i ON i.id = s.item_id AND i.active = 1
             $where
             GROUP BY w.id ORDER BY w.active DESC, w.code"
        )->fetchAll();
    }

    public static function createWarehouse(PDO $db, string $code, string $name, string $location, int $capacity): void
    {
        $stmt = $db->prepare(
            'INSERT INTO warehouses (code, name, location, capacity_pallets) VALUES (:code, :name, :loc, :cap)'
        );
        $stmt->execute(['code' => $code, 'name' => $name, 'loc' => $location, 'cap' => $capacity]);
    }

    public static function updateWarehouse(PDO $db, int $id, string $code, string $name, string $location, int $capacity): void
    {
        $stmt = $db->prepare(
            'UPDATE warehouses SET code = :code, name = :name, location = :loc, capacity_pallets = :cap WHERE id = :id'
        );
        $stmt->execute(['code' => $code, 'name' => $name, 'loc' => $location, 'cap' => $capacity, 'id' => $id]);
    }

    /** Új cikk felvétele; a kód egyedi (DB UNIQUE). */
    public static function createItem(PDO $db, string $code, string $name, string $category, string $unit, ?int $productId, float $minStock, float $unitPrice): void
    {
        $stmt = $db->prepare(
            'INSERT INTO items (code, name, category, unit, product_id, min_stock, unit_price)
             VALUES (:code, :name, :category, :unit, :product, :min, :price)'
        );
        $stmt->execute(['code' => $code, 'name' => $name, 'category' => $category, 'unit' => $unit,
                        'product' => $productId, 'min' => $minStock, 'price' => $unitPrice]);
    }

    public static function updateItem(PDO $db, int $id, string $code, string $name, string $category, string $unit, ?int $productId, float $minStock, float $unitPrice): void
    {
        $stmt = $db->prepare(
            'UPDATE items SET code = :code, name = :name, category = :category, unit = :unit,
                    product_id = :product, min_stock = :min, unit_price = :price WHERE id = :id'
        );
        $stmt->execute(['code' => $code, 'name' => $name, 'category' => $category, 'unit' => $unit,
                        'product' => $productId, 'min' => $minStock, 'price' => $unitPrice, 'id' => $id]);
    }

    /**
     * Készletmozgás rögzítése: a készletet és a mozgásnaplót egy tranzakcióban
     * frissíti. A mennyiség előjeles (bevételezés +, kiadás -).
     */
    public static function recordStockMovement(PDO $db, int $itemId, int $warehouseId, float $signedQty, string $type, string $ref): void
    {
        $db->beginTransaction();
        try {
            $db->prepare(
                'INSERT INTO stock (item_id, warehouse_id, qty) VALUES (:item, :wh, :qty)
                 ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)'
            )->execute(['item' => $itemId, 'wh' => $warehouseId, 'qty' => $signedQty]);
            $db->prepare(
                'INSERT INTO stock_movements (item_id, warehouse_id, qty, type, ref)
                 VALUES (:item, :wh, :qty, :type, :ref)'
            )->execute(['item' => $itemId, 'wh' => $warehouseId, 'qty' => $signedQty, 'type' => $type, 'ref' => $ref]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public static function itemsWithStock(PDO $db, bool $includeInactive = false): array
    {
        $where = $includeInactive ? '' : 'WHERE i.active = 1';
        return $db->query(
            "SELECT i.*, p.name AS product_name,
                    COALESCE(SUM(s.qty), 0) AS total_qty,
                    GROUP_CONCAT(CONCAT(w.code, ': ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM CAST(s.qty AS CHAR))))
                                 ORDER BY w.code SEPARATOR ' · ') AS stock_detail
             FROM items i
             LEFT JOIN products p ON p.id = i.product_id
             LEFT JOIN stock s ON s.item_id = i.id
             LEFT JOIN warehouses w ON w.id = s.warehouse_id
             $where
             GROUP BY i.id ORDER BY i.active DESC, i.category, i.code"
        )->fetchAll();
    }

    public static function stockMovements(PDO $db, int $limit = 15): array
    {
        $stmt = $db->prepare(
            'SELECT mv.*, i.code AS item_code, i.name AS item_name, i.unit, w.code AS warehouse_code
             FROM stock_movements mv
             JOIN items i ON i.id = mv.item_id
             JOIN warehouses w ON w.id = mv.warehouse_id
             ORDER BY mv.created_at DESC, mv.id DESC LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function purchaseOrders(PDO $db): array
    {
        return $db->query(
            'SELECT po.*, pa.name AS partner_name, i.code AS item_code, i.name AS item_name, i.unit
             FROM purchase_orders po
             JOIN partners pa ON pa.id = po.partner_id
             JOIN items i ON i.id = po.item_id
             ORDER BY FIELD(po.status, \'ordered\', \'partially_received\', \'draft\', \'received\', \'cancelled\'), po.due_date'
        )->fetchAll();
    }

    public static function createPurchaseOrder(PDO $db, int $partnerId, int $itemId, float $qty, float $price, string $due): string
    {
        $code = 'BE-' . date('Y') . '-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
        $stmt = $db->prepare(
            'INSERT INTO purchase_orders (code, partner_id, item_id, qty, received, unit_price, status, ordered_date, due_date)
             VALUES (:code, :partner, :item, :qty, 0, :price, :status, CURDATE(), :due)'
        );
        $stmt->execute(['code' => $code, 'partner' => $partnerId, 'item' => $itemId, 'qty' => $qty,
                        'price' => $price, 'status' => 'ordered', 'due' => $due]);
        return $code;
    }

    /**
     * Beszerzés beérkeztetése: a beérkezett mennyiséget növeli (a rendelt
     * mennyiségig), az állapotot frissíti, és a készletet is bevételezi.
     * Null, ha nincs ilyen rendelés.
     */
    public static function receivePurchaseOrder(PDO $db, int $id, float $qty, int $warehouseId): ?array
    {
        $stmt = $db->prepare('SELECT * FROM purchase_orders WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }
        $remaining = max(0.0, (float)$order['qty'] - (float)$order['received']);
        $accepted = min($qty, $remaining);
        if ($accepted <= 0) {
            return ['code' => (string)$order['code'], 'accepted' => 0.0];
        }
        $received = (float)$order['received'] + $accepted;
        $status = $received >= (float)$order['qty'] ? 'received' : 'partially_received';
        $db->prepare('UPDATE purchase_orders SET received = :received, status = :status WHERE id = :id')
            ->execute(['received' => $received, 'status' => $status, 'id' => $id]);
        self::recordStockMovement($db, (int)$order['item_id'], $warehouseId, $accepted, 'receipt', (string)$order['code']);
        return ['code' => (string)$order['code'], 'accepted' => $accepted];
    }

    public static function salesOrders(PDO $db): array
    {
        return $db->query(
            'SELECT so.*, pa.name AS partner_name, p.name AS product_name, p.code AS product_code,
                    o.code AS production_code, o.produced AS production_produced, o.qty AS production_qty
             FROM sales_orders so
             JOIN partners pa ON pa.id = so.partner_id
             JOIN products p ON p.id = so.product_id
             LEFT JOIN orders o ON o.id = so.production_order_id
             ORDER BY FIELD(so.status, \'in_production\', \'confirmed\', \'shipped\', \'draft\', \'delivered\', \'cancelled\'), so.due_date'
        )->fetchAll();
    }

    public static function createSalesOrder(PDO $db, int $partnerId, int $productId, int $qty, float $price, string $due): string
    {
        $code = 'VE-' . date('Y') . '-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
        $stmt = $db->prepare(
            'INSERT INTO sales_orders (code, partner_id, product_id, production_order_id, qty, delivered, unit_price, status, due_date)
             VALUES (:code, :partner, :product, NULL, :qty, 0, :price, :status, :due)'
        );
        $stmt->execute(['code' => $code, 'partner' => $partnerId, 'product' => $productId, 'qty' => $qty,
                        'price' => $price, 'status' => 'confirmed', 'due' => $due]);
        return $code;
    }

    /**
     * Értékesítés kiszállítása: a leszállított mennyiséget növeli (a rendelt
     * mennyiségig), az állapotot frissíti, és a termékhez kapcsolt késztermék
     * készletét csökkenti a legnagyobb készletű raktárban, ha van ilyen cikk.
     */
    public static function deliverSalesOrder(PDO $db, int $id, int $qty): ?array
    {
        $stmt = $db->prepare('SELECT * FROM sales_orders WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }
        $remaining = max(0, (int)$order['qty'] - (int)$order['delivered']);
        $accepted = min($qty, $remaining);
        if ($accepted <= 0) {
            return ['code' => (string)$order['code'], 'accepted' => 0];
        }
        $delivered = (int)$order['delivered'] + $accepted;
        $status = $delivered >= (int)$order['qty'] ? 'delivered' : 'shipped';
        $db->prepare('UPDATE sales_orders SET delivered = :delivered, status = :status WHERE id = :id')
            ->execute(['delivered' => $delivered, 'status' => $status, 'id' => $id]);
        $stmt = $db->prepare(
            'SELECT s.item_id, s.warehouse_id FROM stock s JOIN items i ON i.id = s.item_id
             WHERE i.product_id = :product ORDER BY s.qty DESC LIMIT 1'
        );
        $stmt->execute(['product' => (int)$order['product_id']]);
        $stock = $stmt->fetch();
        if ($stock) {
            self::recordStockMovement($db, (int)$stock['item_id'], (int)$stock['warehouse_id'],
                -(float)$accepted, 'issue', (string)$order['code']);
        }
        return ['code' => (string)$order['code'], 'accepted' => $accepted];
    }

    /** ERP áttekintő KPI-k egy lekérdezés-csomagban. */
    public static function erpKpis(PDO $db): array
    {
        $stockValue = (float)$db->query(
            'SELECT COALESCE(SUM(s.qty * i.unit_price), 0) FROM stock s
             JOIN items i ON i.id = s.item_id AND i.active = 1
             JOIN warehouses w ON w.id = s.warehouse_id AND w.active = 1'
        )->fetchColumn();
        $openPurchase = $db->query(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM((qty - received) * unit_price), 0) AS value
             FROM purchase_orders WHERE status IN ('ordered', 'partially_received')"
        )->fetch();
        $openSales = $db->query(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM((qty - delivered) * unit_price), 0) AS value
             FROM sales_orders WHERE status IN ('confirmed', 'in_production', 'shipped')"
        )->fetch();
        $belowMin = $db->query(
            'SELECT i.code, i.name, i.unit, i.min_stock, COALESCE(SUM(s.qty), 0) AS total_qty
             FROM items i LEFT JOIN stock s ON s.item_id = i.id
             WHERE i.active = 1
             GROUP BY i.id HAVING total_qty < i.min_stock ORDER BY (i.min_stock - COALESCE(SUM(s.qty), 0)) DESC'
        )->fetchAll();
        $byCategory = $db->query(
            'SELECT i.category, COALESCE(SUM(s.qty * i.unit_price), 0) AS value
             FROM items i LEFT JOIN stock s ON s.item_id = i.id
             WHERE i.active = 1
             GROUP BY i.category ORDER BY value DESC'
        )->fetchAll();
        return [
            'stock_value' => $stockValue,
            'open_purchase_count' => (int)$openPurchase['cnt'],
            'open_purchase_value' => (float)$openPurchase['value'],
            'open_sales_count' => (int)$openSales['cnt'],
            'open_sales_value' => (float)$openSales['value'],
            'below_min' => $belowMin,
            'by_category' => $byCategory,
        ];
    }


    // --- Andon ---

    /** Nyitott és nyugtázott Andon-hívások, legrégebbi elöl (eszkalációs sorrend). */
    public static function andonCalls(PDO $db): array
    {
        return $db->query(
            "SELECT a.*, m.name AS machine_name
             FROM andon_calls a JOIN machines m ON m.id = a.machine_id
             WHERE a.status IN ('open', 'acknowledged') AND m.active = 1
             ORDER BY FIELD(a.status, 'open', 'acknowledged'), a.created_at, a.id"
        )->fetchAll();
    }

    public static function createAndonCall(PDO $db, int $machineId, string $type, string $createdBy): int
    {
        $stmt = $db->prepare(
            "INSERT INTO andon_calls (machine_id, type, status, created_by) VALUES (:m, :t, 'open', :by)"
        );
        $stmt->execute(['m' => $machineId, 't' => $type, 'by' => $createdBy]);
        return (int)$db->lastInsertId();
    }

    /** Állapotátmenet csak előre: open -> acknowledged -> resolved. */
    public static function updateAndonCall(PDO $db, int $id, string $status): bool
    {
        if ($status === 'acknowledged') {
            $stmt = $db->prepare(
                "UPDATE andon_calls SET status = 'acknowledged', acknowledged_at = NOW()
                 WHERE id = :id AND status = 'open'"
            );
        } elseif ($status === 'resolved') {
            $stmt = $db->prepare(
                "UPDATE andon_calls SET status = 'resolved', resolved_at = NOW()
                 WHERE id = :id AND status IN ('open', 'acknowledged')"
            );
        } else {
            return false;
        }
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    // --- Törlés / inaktiválás (Jenő kérése, 2026-12-23) ---
    //
    // Elv: fizikai törlés csak akkor, ha nincs hivatkozó történeti adat.
    // Ha van hivatkozás (rendelés, telemetria, készletmozgás, mérés stb.),
    // az elem inaktív lesz (active = 0): a történet megmarad, az elem
    // eltűnik a választókból és az összesítőkből, de visszaaktiválható.
    // Felhasználó sosem törlődik, csak inaktiválódik (belépés tiltva).

    /** Entitásonként a hivatkozó történeti sorokat számoló lekérdezések. */
    private const LIFECYCLE_REFS = [
        'machines' => [
            'SELECT COUNT(*) FROM telemetry WHERE machine_id = :id',
            'SELECT COUNT(*) FROM orders WHERE machine_id = :id',
            'SELECT COUNT(*) FROM tools WHERE machine_id = :id',
            'SELECT COUNT(*) FROM maintenance_tasks WHERE machine_id = :id',
            'SELECT COUNT(*) FROM machine_oee_history WHERE machine_id = :id',
            'SELECT COUNT(*) FROM alerts WHERE machine_id = :id',
            'SELECT COUNT(*) FROM andon_calls WHERE machine_id = :id',
        ],
        'tools' => [
            'SELECT COUNT(*) FROM maintenance_tasks WHERE tool_id = :id',
            // Használt szerszám (van löketszám-története) sem törölhető.
            'SELECT IF(shots_total > 0, 1, 0) FROM tools WHERE id = :id',
        ],
        'products' => [
            'SELECT COUNT(*) FROM orders WHERE product_id = :id',
            'SELECT COUNT(*) FROM tools WHERE product_id = :id',
            'SELECT COUNT(*) FROM measurements WHERE product_id = :id',
            'SELECT COUNT(*) FROM capa_tickets WHERE product_id = :id',
            'SELECT COUNT(*) FROM items WHERE product_id = :id',
            'SELECT COUNT(*) FROM sales_orders WHERE product_id = :id',
        ],
        'partners' => [
            'SELECT COUNT(*) FROM purchase_orders WHERE partner_id = :id',
            'SELECT COUNT(*) FROM sales_orders WHERE partner_id = :id',
        ],
        'items' => [
            'SELECT COUNT(*) FROM stock WHERE item_id = :id',
            'SELECT COUNT(*) FROM stock_movements WHERE item_id = :id',
            'SELECT COUNT(*) FROM purchase_orders WHERE item_id = :id',
        ],
        'warehouses' => [
            'SELECT COUNT(*) FROM stock WHERE warehouse_id = :id',
            'SELECT COUNT(*) FROM stock_movements WHERE warehouse_id = :id',
        ],
        'users' => [],
    ];

    /** Hivatkozó történeti sorok száma; 0 esetén fizikailag törölhető. */
    public static function referenceCount(PDO $db, string $entity, int $id): int
    {
        $total = 0;
        foreach (self::LIFECYCLE_REFS[$entity] ?? [] as $sql) {
            $stmt = $db->prepare($sql);
            $stmt->execute(['id' => $id]);
            $total += (int)$stmt->fetchColumn();
        }
        return $total;
    }

    /** @param int[] $ids @return array<int,int> id => hivatkozások száma */
    public static function referenceCounts(PDO $db, string $entity, array $ids): array
    {
        $counts = [];
        foreach ($ids as $id) {
            $counts[(int)$id] = self::referenceCount($db, $entity, (int)$id);
        }
        return $counts;
    }

    /**
     * Törlés vagy inaktiválás a hivatkozások alapján.
     * @return array{result:string, label:string, refs:int}
     *   result: deleted | deactivated | not_found | protected_demo |
     *           protected_last_admin | already_inactive
     */
    public static function deleteOrDeactivate(PDO $db, string $entity, int $id): array
    {
        if (!isset(self::LIFECYCLE_REFS[$entity])) {
            return ['result' => 'not_found', 'label' => '', 'refs' => 0];
        }
        $labelField = $entity === 'machines' ? 'name' : ($entity === 'users' ? 'username' : 'code');
        $stmt = $db->prepare("SELECT $labelField AS label, active FROM $entity WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['result' => 'not_found', 'label' => '', 'refs' => 0];
        }
        $label = (string)$row['label'];
        if (!(int)$row['active']) {
            return ['result' => 'already_inactive', 'label' => $label, 'refs' => 0];
        }
        if ($entity === 'users') {
            $stmt = $db->prepare("SELECT role FROM users WHERE id = :id");
            $stmt->execute(['id' => $id]);
            if ($stmt->fetchColumn() === 'superadmin') {
                return ['result' => 'protected_superadmin', 'label' => $label, 'refs' => 0];
            }
            if ($label === 'demo') {
                return ['result' => 'protected_demo', 'label' => $label, 'refs' => 0];
            }
            $stmt = $db->prepare("SELECT role FROM users WHERE id = :id");
            $stmt->execute(['id' => $id]);
            if ($stmt->fetchColumn() === 'admin'
                && (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1")->fetchColumn() <= 1) {
                return ['result' => 'protected_last_admin', 'label' => $label, 'refs' => 0];
            }
            $db->prepare('UPDATE users SET active = 0 WHERE id = :id')->execute(['id' => $id]);
            return ['result' => 'deactivated', 'label' => $label, 'refs' => 0];
        }
        $refs = self::referenceCount($db, $entity, $id);
        if ($refs === 0) {
            try {
                $db->prepare("DELETE FROM $entity WHERE id = :id")->execute(['id' => $id]);
                return ['result' => 'deleted', 'label' => $label, 'refs' => 0];
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? null) !== 1451) {
                    throw $e;
                }
                // Váratlan FK-hivatkozás: inaktiválásra váltunk, nem hibázunk.
                $refs = 1;
            }
        }
        $ownTransaction = !$db->inTransaction();
        if ($ownTransaction) {
            $db->beginTransaction();
        }
        try {
            if ($entity === 'machines') {
                // Kivonás: a token érvényét veszti, aktuális rendelés és
                // nyitott Andon-hívás nem maradhat a gépen.
                $db->prepare('UPDATE machines SET active = 0, api_token_hash = NULL, current_order_id = NULL WHERE id = :id')
                    ->execute(['id' => $id]);
                $db->prepare("UPDATE andon_calls SET status = 'resolved', resolved_at = NOW()
                              WHERE machine_id = :id AND status IN ('open', 'acknowledged')")
                    ->execute(['id' => $id]);
            } elseif ($entity === 'tools') {
                $db->prepare("UPDATE tools SET active = 0, status = 'retired', machine_id = NULL WHERE id = :id")
                    ->execute(['id' => $id]);
            } else {
                $db->prepare("UPDATE $entity SET active = 0 WHERE id = :id")->execute(['id' => $id]);
            }
            if ($ownTransaction) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($ownTransaction) {
                $db->rollBack();
            }
            throw $e;
        }
        return ['result' => 'deactivated', 'label' => $label, 'refs' => $refs];
    }

    /** Visszaaktiválás; gépnél a token nem áll vissza, újat kell generálni. */
    public static function reactivate(PDO $db, string $entity, int $id): ?string
    {
        if (!isset(self::LIFECYCLE_REFS[$entity])) {
            return null;
        }
        $labelField = $entity === 'machines' ? 'name' : ($entity === 'users' ? 'username' : 'code');
        $stmt = $db->prepare("SELECT $labelField AS label FROM $entity WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $label = $stmt->fetchColumn();
        if ($label === false) {
            return null;
        }
        if ($entity === 'tools') {
            $db->prepare("UPDATE tools SET active = 1, status = 'available' WHERE id = :id")
                ->execute(['id' => $id]);
        } else {
            $db->prepare("UPDATE $entity SET active = 1 WHERE id = :id")->execute(['id' => $id]);
        }
        return (string)$label;
    }

    public static function changeOwnPassword(PDO $db, string $username, string $password): void
    {
        $db->prepare('UPDATE users SET password_hash = :p, must_change_password = 0 WHERE username = :u')
            ->execute(['p' => password_hash($password, PASSWORD_DEFAULT), 'u' => $username]);
    }

    public static function findUser(PDO $db, string $username): ?array
    {
        $stmt = $db->prepare('SELECT * FROM users WHERE username = :u');
        $stmt->execute(['u' => $username]);
        $user = $stmt->fetch();
        return $user ?: null;
    }
}
