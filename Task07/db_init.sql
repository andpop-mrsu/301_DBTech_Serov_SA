
PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

-- 1. Сотрудники
CREATE TABLE employees (
    id INTEGER PRIMARY KEY,
    full_name TEXT NOT NULL,
    phone TEXT UNIQUE,
    hire_date TEXT NOT NULL DEFAULT (date('now')),
    dismissal_date TEXT,
    salary_percent REAL NOT NULL
        CHECK (salary_percent BETWEEN 0 AND 100),
    CHECK (
        dismissal_date IS NULL
        OR dismissal_date >= hire_date
    )
);

-- 2. Боксы автомойки
CREATE TABLE boxes (
    id INTEGER PRIMARY KEY,
    box_number INTEGER NOT NULL UNIQUE,
    is_active INTEGER NOT NULL DEFAULT 1
        CHECK (is_active IN (0, 1))
);

-- 3. Клиенты
CREATE TABLE clients (
    id INTEGER PRIMARY KEY,
    full_name TEXT NOT NULL,
    phone TEXT NOT NULL UNIQUE
);

-- 4. Категории автомобилей
CREATE TABLE vehicle_categories (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL UNIQUE
);

-- 5. Автомобили
CREATE TABLE vehicles (
    id INTEGER PRIMARY KEY,
    client_id INTEGER NOT NULL,
    category_id INTEGER NOT NULL,
    plate_number TEXT NOT NULL UNIQUE,
    brand TEXT NOT NULL,
    model TEXT,
    FOREIGN KEY (client_id)
        REFERENCES clients(id)
        ON DELETE RESTRICT,
    FOREIGN KEY (category_id)
        REFERENCES vehicle_categories(id)
        ON DELETE RESTRICT
);

-- 6. Услуги
CREATE TABLE services (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL UNIQUE,
    description TEXT
);

-- 7. Цены и продолжительность услуг
CREATE TABLE service_prices (
    id INTEGER PRIMARY KEY,
    service_id INTEGER NOT NULL,
    category_id INTEGER NOT NULL,
    price REAL NOT NULL CHECK (price >= 0),
    duration_minutes INTEGER NOT NULL
        CHECK (duration_minutes > 0),
    UNIQUE (service_id, category_id),
    FOREIGN KEY (service_id)
        REFERENCES services(id)
        ON DELETE RESTRICT,
    FOREIGN KEY (category_id)
        REFERENCES vehicle_categories(id)
        ON DELETE RESTRICT
);

-- 8. Предварительная запись
CREATE TABLE appointments (
    id INTEGER PRIMARY KEY,
    vehicle_id INTEGER NOT NULL,
    employee_id INTEGER NOT NULL,
    box_id INTEGER NOT NULL,
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'planned'
        CHECK (status IN (
            'planned', 'completed', 'cancelled'
        )),
    CHECK (end_time > start_time),
    FOREIGN KEY (vehicle_id)
        REFERENCES vehicles(id)
        ON DELETE RESTRICT,
    FOREIGN KEY (employee_id)
        REFERENCES employees(id)
        ON DELETE RESTRICT,
    FOREIGN KEY (box_id)
        REFERENCES boxes(id)
        ON DELETE RESTRICT
);

-- 9. Услуги в записи
CREATE TABLE appointment_services (
    appointment_id INTEGER NOT NULL,
    service_price_id INTEGER NOT NULL,
    PRIMARY KEY (appointment_id, service_price_id),
    FOREIGN KEY (appointment_id)
        REFERENCES appointments(id)
        ON DELETE CASCADE,
    FOREIGN KEY (service_price_id)
        REFERENCES service_prices(id)
        ON DELETE RESTRICT
);

-- 10. Выполненные работы
CREATE TABLE completed_works (
    id INTEGER PRIMARY KEY,
    appointment_id INTEGER NOT NULL,
    employee_id INTEGER NOT NULL,
    service_price_id INTEGER NOT NULL,
    completed_at TEXT NOT NULL
        DEFAULT (datetime('now')),
    actual_price REAL NOT NULL
        CHECK (actual_price >= 0),
    salary_percent REAL NOT NULL
        CHECK (salary_percent BETWEEN 0 AND 100),
    FOREIGN KEY (appointment_id)
        REFERENCES appointments(id)
        ON DELETE RESTRICT,
    FOREIGN KEY (employee_id)
        REFERENCES employees(id)
        ON DELETE RESTRICT,
    FOREIGN KEY (service_price_id)
        REFERENCES service_prices(id)
        ON DELETE RESTRICT
);

-- Запрет пересечения записей по боксу и мастеру
CREATE TRIGGER check_appointment_overlap
BEFORE INSERT ON appointments
WHEN NEW.status != 'cancelled'
BEGIN
    SELECT RAISE(ABORT, 'Box or employee is busy')
    WHERE EXISTS (
        SELECT 1
        FROM appointments a
        WHERE a.status != 'cancelled'
          AND NEW.start_time < a.end_time
          AND NEW.end_time > a.start_time
          AND (
              a.box_id = NEW.box_id
              OR a.employee_id = NEW.employee_id
          )
    );
END;

-- Аналогичная проверка при изменении записи
CREATE TRIGGER check_appointment_overlap_update
BEFORE UPDATE ON appointments
WHEN NEW.status != 'cancelled'
BEGIN
    SELECT RAISE(ABORT, 'Box or employee is busy')
    WHERE EXISTS (
        SELECT 1
        FROM appointments a
        WHERE a.id != OLD.id
          AND a.status != 'cancelled'
          AND NEW.start_time < a.end_time
          AND NEW.end_time > a.start_time
          AND (
              a.box_id = NEW.box_id
              OR a.employee_id = NEW.employee_id
          )
    );
END;

-- ТЕСТОВЫЕ ДАННЫЕ

-- Сотрудники
INSERT INTO employees
(full_name, phone, hire_date, salary_percent)
VALUES
('Иванов Иван Иванович', '+79001111111', '2025-01-10', 30),
('Петров Петр Сергеевич', '+79002222222', '2025-03-15', 35),
('Сидоров Алексей Викторович', '+79003333333', '2025-05-20', 30);

-- Боксы автомойки
INSERT INTO boxes (box_number)
VALUES (1), (2), (3);

-- Клиенты
INSERT INTO clients (full_name, phone)
VALUES
('Смирнов Александр', '+79101111111'),
('Кузнецов Дмитрий', '+79102222222'),
('Волков Сергей', '+79103333333');

-- Категории автомобилей
INSERT INTO vehicle_categories (name)
VALUES
('Седан'),
('Внедорожник'),
('Минивэн');

-- Автомобили
INSERT INTO vehicles
(client_id, category_id, plate_number, brand, model)
VALUES
(1, 1, 'А111АА77', 'Toyota', 'Camry'),
(2, 2, 'В222ВВ77', 'BMW', 'X5'),
(3, 3, 'С333СС77', 'Kia', 'Carnival');

-- Услуги
INSERT INTO services (name, description)
VALUES
('Мойка кузова', 'Наружная мойка автомобиля'),
('Химчистка', 'Полная химчистка салона'),
('Полировка', 'Полировка кузова');

-- Цены и продолжительность услуг
INSERT INTO service_prices
(service_id, category_id, price, duration_minutes)
VALUES
(1, 1, 800, 30),
(1, 2, 1200, 40),
(1, 3, 1400, 45),
(2, 1, 3500, 120),
(2, 2, 4500, 150),
(2, 3, 5000, 160),
(3, 1, 2500, 90),
(3, 2, 3200, 110),
(3, 3, 3500, 120);

-- Предварительные записи
INSERT INTO appointments
(vehicle_id, employee_id, box_id,
 start_time, end_time, status)
VALUES
(1, 1, 1, '2026-12-12 09:00:00',
 '2026-12-12 09:30:00', 'completed'),
(2, 2, 2, '2026-12-12 10:00:00',
 '2026-12-12 10:40:00', 'completed'),
(3, 3, 3, '2026-12-12 11:00:00',
 '2026-12-16 11:45:00', 'planned');

-- Услуги в записях
INSERT INTO appointment_services
(appointment_id, service_price_id)
VALUES
(1, 1),
(2, 2),
(3, 3);

-- Выполненные работы
INSERT INTO completed_works
(appointment_id, employee_id, service_price_id,
 completed_at, actual_price, salary_percent)
VALUES
(1, 1, 1, '2026-12-12 09:30:00', 800, 30),
(2, 2, 2, '2026-12-12 10:40:00', 1200, 35);

COMMIT;
