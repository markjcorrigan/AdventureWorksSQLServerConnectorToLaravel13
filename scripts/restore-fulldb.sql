-- Restores the full AdventureWorks (OLTP) as database [AdventureWorks] for Phase 7 load tests.
-- Run as the SQL admin:  sqlcmd -S localhost -E -C -b -I -i scripts\restore-fulldb.sql
USE master;
GO
IF DB_ID('AdventureWorks') IS NOT NULL ALTER DATABASE [AdventureWorks] SET SINGLE_USER WITH ROLLBACK IMMEDIATE;
GO
RESTORE DATABASE [AdventureWorks] FROM DISK = 'C:\SQL2025\backup\AdventureWorks2022.bak' WITH REPLACE,
    MOVE 'AdventureWorks2022'      TO 'C:\Program Files\Microsoft SQL Server\MSSQL17.MSSQLSERVER\MSSQL\DATA\AdventureWorks.mdf',
    MOVE 'AdventureWorks2022_log'  TO 'C:\Program Files\Microsoft SQL Server\MSSQL17.MSSQLSERVER\MSSQL\DATA\AdventureWorks_log.ldf';
GO
ALTER DATABASE [AdventureWorks] SET MULTI_USER;
GO
USE [AdventureWorks];
GO
IF USER_ID('laravel_user') IS NULL CREATE USER laravel_user FOR LOGIN laravel_user;
ALTER ROLE db_datareader ADD MEMBER laravel_user;     -- read the whole database; no write rights outside schema lab
IF USER_ID('laravel_ro') IS NULL CREATE USER laravel_ro FOR LOGIN laravel_ro;
ALTER ROLE db_datareader ADD MEMBER laravel_ro;
GO
IF SCHEMA_ID('lab') IS NULL EXEC('CREATE SCHEMA lab');
GO
IF OBJECT_ID('lab.LoadWrites') IS NULL
CREATE TABLE lab.LoadWrites (
    id        bigint IDENTITY(1,1) PRIMARY KEY,
    worker    int NOT NULL,
    created   datetime2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
    payload   nvarchar(200) NULL
);
GO
GRANT SELECT, INSERT, UPDATE, DELETE ON SCHEMA::lab TO laravel_user;
GRANT EXECUTE ON SCHEMA::lab TO laravel_user;
GO
SELECT 'orders' t, COUNT(*) n FROM Sales.SalesOrderHeader
UNION ALL SELECT 'order lines', COUNT(*) FROM Sales.SalesOrderDetail
UNION ALL SELECT 'people', COUNT(*) FROM Person.Person
UNION ALL SELECT 'products', COUNT(*) FROM Production.Product
UNION ALL SELECT 'transaction history', COUNT(*) FROM Production.TransactionHistory;
GO
