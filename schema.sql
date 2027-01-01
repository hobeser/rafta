CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS branches (
  id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY, username TEXT NOT NULL UNIQUE COLLATE NOCASE, password TEXT NOT NULL,
  role TEXT NOT NULL CHECK (role IN ('admin','staff')),
  branch_id INTEGER REFERENCES branches(id), active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS products (
  id INTEGER PRIMARY KEY, name TEXT NOT NULL, name_search TEXT NOT NULL, barcode TEXT UNIQUE,
  category TEXT NOT NULL DEFAULT '', price INTEGER NOT NULL DEFAULT 0 CHECK (price >= 0),
  cost INTEGER NOT NULL DEFAULT 0 CHECK (cost >= 0), low_stock INTEGER NOT NULL DEFAULT 0,
  active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, vat_rate INTEGER);
CREATE TABLE IF NOT EXISTS stock (
  product_id INTEGER NOT NULL REFERENCES products(id), branch_id INTEGER NOT NULL REFERENCES branches(id),
  qty INTEGER NOT NULL DEFAULT 0 CHECK (qty >= 0), PRIMARY KEY (product_id, branch_id));
CREATE TABLE IF NOT EXISTS movements (
  id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL REFERENCES products(id),
  branch_id INTEGER NOT NULL REFERENCES branches(id), delta INTEGER NOT NULL, reason TEXT NOT NULL,
  note TEXT NOT NULL DEFAULT '', user_id INTEGER REFERENCES users(id), created_at TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS movements_product ON movements(product_id, id);
CREATE TABLE IF NOT EXISTS sales (
  id INTEGER PRIMARY KEY, token TEXT NOT NULL UNIQUE, branch_id INTEGER NOT NULL REFERENCES branches(id),
  user_id INTEGER NOT NULL REFERENCES users(id), subtotal INTEGER NOT NULL, discount INTEGER NOT NULL,
  total INTEGER NOT NULL, cash INTEGER NOT NULL, card INTEGER NOT NULL, created_at TEXT NOT NULL,
  voided_at TEXT, voided_by INTEGER REFERENCES users(id));
CREATE INDEX IF NOT EXISTS sales_time ON sales(created_at);
CREATE TABLE IF NOT EXISTS sale_items (
  id INTEGER PRIMARY KEY, sale_id INTEGER NOT NULL REFERENCES sales(id),
  product_id INTEGER NOT NULL REFERENCES products(id), name TEXT NOT NULL,
  qty INTEGER NOT NULL CHECK (qty > 0), price INTEGER NOT NULL, cost INTEGER NOT NULL,
  vat_rate INTEGER, paid INTEGER, vat INTEGER NOT NULL DEFAULT 0);
CREATE INDEX IF NOT EXISTS sale_items_sale ON sale_items(sale_id);
CREATE TABLE IF NOT EXISTS returns (
  id INTEGER PRIMARY KEY, token TEXT NOT NULL UNIQUE, sale_id INTEGER NOT NULL REFERENCES sales(id),
  user_id INTEGER NOT NULL REFERENCES users(id), total INTEGER NOT NULL CHECK (total >= 0),
  method TEXT NOT NULL CHECK (method IN ('cash','card')), created_at TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS returns_sale ON returns(sale_id);
CREATE INDEX IF NOT EXISTS returns_time ON returns(created_at);
CREATE TABLE IF NOT EXISTS return_items (
  id INTEGER PRIMARY KEY, return_id INTEGER NOT NULL REFERENCES returns(id),
  sale_item_id INTEGER NOT NULL REFERENCES sale_items(id),
  qty INTEGER NOT NULL CHECK (qty > 0), amount INTEGER NOT NULL CHECK (amount >= 0),
  vat INTEGER NOT NULL DEFAULT 0);
CREATE INDEX IF NOT EXISTS return_items_return ON return_items(return_id);
CREATE INDEX IF NOT EXISTS return_items_sale ON return_items(sale_item_id);
CREATE TABLE IF NOT EXISTS transfers (
  id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL REFERENCES products(id),
  from_branch INTEGER NOT NULL REFERENCES branches(id), to_branch INTEGER NOT NULL REFERENCES branches(id),
  qty INTEGER NOT NULL CHECK (qty > 0),
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
  user_id INTEGER NOT NULL REFERENCES users(id), decided_by INTEGER REFERENCES users(id),
  created_at TEXT NOT NULL, decided_at TEXT);
CREATE TABLE IF NOT EXISTS login_attempts (id INTEGER PRIMARY KEY, who TEXT NOT NULL, at INTEGER NOT NULL);
