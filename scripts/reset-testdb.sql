-- Rebuilds the QA database AdventureWorksLT_Test from the .bak and seeds edge-case rows.
-- Run as the SQL admin (Windows auth) from the project root:
--   sqlcmd -S localhost -E -C -b -i scripts\reset-testdb.sql
-- Never touches AdventureWorksLT (the demo copy).
:setvar DB AdventureWorksLT_Test
USE master;
GO
IF DB_ID('$(DB)') IS NOT NULL ALTER DATABASE [$(DB)] SET SINGLE_USER WITH ROLLBACK IMMEDIATE;
GO
RESTORE DATABASE [$(DB)] FROM DISK = 'C:\SQL2025\backup\AdventureWorksLT2022.bak' WITH REPLACE,
    MOVE 'AdventureWorksLT2022_Data' TO 'C:\Program Files\Microsoft SQL Server\MSSQL17.MSSQLSERVER\MSSQL\DATA\$(DB).mdf',
    MOVE 'AdventureWorksLT2022_Log'  TO 'C:\Program Files\Microsoft SQL Server\MSSQL17.MSSQLSERVER\MSSQL\DATA\$(DB)_log.ldf';
GO
ALTER DATABASE [$(DB)] SET MULTI_USER;
GO
USE [$(DB)];
GO
-- Orphaned users from the backup (none expected) and our two logins.
IF USER_ID('laravel_user') IS NULL CREATE USER laravel_user FOR LOGIN laravel_user;
ALTER ROLE db_datareader ADD MEMBER laravel_user;
ALTER ROLE db_datawriter ADD MEMBER laravel_user;
GRANT SHOWPLAN TO laravel_user; -- Query Lab plan view
IF USER_ID('laravel_ro') IS NULL CREATE USER laravel_ro FOR LOGIN laravel_ro;
ALTER ROLE db_datareader ADD MEMBER laravel_ro;
GO
:r scripts\phase5-setup.sql
GO
USE [$(DB)];
GO
-- ---- Seeded edge cases (all names start with EDGE) --------------------------------
INSERT INTO SalesLT.ProductCategory (Name) VALUES (N'EDGE Parent');
DECLARE @parent int = SCOPE_IDENTITY();
INSERT INTO SalesLT.ProductCategory (Name, ParentProductCategoryID) VALUES (N'EDGE Child', @parent);
INSERT INTO SalesLT.ProductCategory (Name) VALUES (N'EDGE Empty');

INSERT INTO SalesLT.Product (Name, ProductNumber, Color, StandardCost, ListPrice, Size, Weight, ProductCategoryID, SellStartDate, DiscontinuedDate) VALUES
 (N'EDGE 100% Cotton Sock',     N'EDGE-001', NULL,    1.00,  2.00,  NULL, NULL,  @parent, '2020-01-01', NULL),
 (N'EDGE under_score Bike',     N'EDGE-002', N'Red',  2.00,  4.00,  N'M', 1.50,  @parent, '2020-01-01', NULL),
 (N'EDGE [bracket] Helmet',     N'EDGE-003', N'Red',  3.00,  6.00,  N'L', 0.25,  @parent, '2020-01-01', NULL),
 (N'EDGE O''Brien''s Pump',     N'EDGE-004', N'Red',  4.00,  8.00,  NULL, NULL,  @parent, '2020-01-01', NULL),
 (N'EDGE ' + NCHAR(26085) + NCHAR(26412) + NCHAR(35486) + N' ' + NCHAR(241) + N' ' + NCHAR(55357) + NCHAR(56832) + N' Glove',
                                N'EDGE-005', N'Blue', 5.00, 10.00, NULL, NULL,  @parent, '2020-01-01', NULL),
 (REPLICATE(N'E', 50),          N'EDGE-006', N'Blue', 6.00, 12.00, NULL, NULL,  @parent, '2020-01-01', NULL),
 (N'EDGE Free Item',            N'EDGE-007', N'Blue', 0.00,  0.00, NULL, 0.01,  @parent, '2020-01-01', NULL),
 (N'EDGE Pricey',               N'EDGE-008', N'Blue', 999999.99, 999999999.99, NULL, 999999.99, @parent, '2020-01-01', NULL),
 (N'EDGE Discontinued',         N'EDGE-009', N'Blue', 9.00, 18.00, NULL, NULL,  @parent, '2019-01-01', '2020-06-30'),
 (N'EDGE Back\slash Item',      N'EDGE-010', N'Blue', 1.00,  2.00, NULL, NULL,  @parent, '2020-01-01', NULL),
 (N'EDGE Uncategorised',        N'EDGE-011', NULL,    1.00,  2.00, NULL, NULL,  NULL,    '2020-01-01', NULL);

INSERT INTO SalesLT.Customer (NameStyle, FirstName, LastName, CompanyName, EmailAddress, Phone, PasswordHash, PasswordSalt) VALUES
 (0, N'EDGE Zo' + NCHAR(235), N'O''Neil', N'EDGE Ltd', N'edge.zoe@example.test', N'555-0100', 'x', 'x'),
 (0, N'EDGE Nulls', N'Everywhere', NULL, NULL, NULL, 'x', 'x'),
 (0, REPLICATE(N'F', 50), REPLICATE(N'L', 50), REPLICATE(N'C', 128), N'edge.long@example.test', REPLICATE(N'9', 25), 'x', 'x');
GO
SELECT 'products' t, COUNT(*) n FROM SalesLT.Product UNION ALL SELECT 'edge products', COUNT(*) FROM SalesLT.Product WHERE ProductNumber LIKE 'EDGE-%' UNION ALL SELECT 'edge customers', COUNT(*) FROM SalesLT.Customer WHERE FirstName LIKE 'EDGE%' OR LastName = 'Everywhere';
GO
