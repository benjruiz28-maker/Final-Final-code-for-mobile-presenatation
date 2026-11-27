-- Run this once after importing the inventory database.
-- Keep product history after a product is deleted.
ALTER TABLE stock_logs DROP FOREIGN KEY fk_logs_product;
