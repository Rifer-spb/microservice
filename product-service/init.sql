CREATE TABLE IF NOT EXISTS products (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    sku VARCHAR(64) UNIQUE NOT NULL,
    name VARCHAR(255) NOT NULL,
    price_cents INTEGER NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'USD',
    stock_quantity INTEGER NOT NULL DEFAULT 0
);

INSERT INTO products (id, sku, name, price_cents, currency, stock_quantity) VALUES
    ('11111111-1111-1111-1111-111111111111', 'LAPTOP-001', 'ThinkPad X1 Carbon', 189900, 'USD', 15),
    ('22222222-2222-2222-2222-222222222222', 'MOUSE-001', 'Logitech MX Master 3', 9900, 'USD', 200),
    ('33333333-3333-3333-3333-333333333333', 'KEYBOARD-001', 'Keychron K8 Pro', 11900, 'USD', 0)
ON CONFLICT (sku) DO NOTHING;
