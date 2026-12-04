-- Run: sqlcmd -S localhost -E -C -b -I -i scripts\lab-scratch.sql
-- 1) Scratch table for the Query Lab deadlock and timeout demos (laravel_user has write access to schema lab, but not CREATE TABLE).
USE AdventureWorks;
IF OBJECT_ID('lab.DeadlockDemo') IS NULL
    CREATE TABLE lab.DeadlockDemo (id int NOT NULL PRIMARY KEY, v int NOT NULL);
IF NOT EXISTS (SELECT 1 FROM lab.DeadlockDemo) INSERT INTO lab.DeadlockDemo (id, v) VALUES (1, 0), (2, 0);
-- 2) Query plan view: SHOWPLAN lets the login ask for execution plans (it does not allow reading extra data).
GRANT SHOWPLAN TO laravel_user;
GO
USE AdventureWorksLT;
GRANT SHOWPLAN TO laravel_user;
GO
USE AdventureWorksLT_Test;
GRANT SHOWPLAN TO laravel_user;
GO
-- 3) Connection pool view: lets laravel_user see other sessions in sys.dm_exec_sessions (server-wide, lab only).
USE master;
GRANT VIEW SERVER STATE TO laravel_user;
GO
-- 4) Index advisor demo: a 200,000 row table with no index on customer_id, and the right to create/drop indexes on it.
--    ALTER on schema lab lets laravel_user build and drop indexes on lab tables only (nothing else in the database).
USE AdventureWorks;
IF OBJECT_ID('lab.IndexDemo') IS NULL
BEGIN
    CREATE TABLE lab.IndexDemo (
        id int IDENTITY(1,1) NOT NULL CONSTRAINT PK_IndexDemo PRIMARY KEY,
        customer_id int NOT NULL, status tinyint NOT NULL, created datetime2 NOT NULL,
        amount decimal(10,2) NOT NULL, note nvarchar(50) NULL);
    INSERT INTO lab.IndexDemo (customer_id, status, created, amount, note)
    SELECT TOP 200000 ABS(CHECKSUM(NEWID())) % 20000 + 1, ABS(CHECKSUM(NEWID())) % 5,
           DATEADD(MINUTE, -(ABS(CHECKSUM(NEWID())) % 1000000), SYSDATETIME()),
           CAST(ABS(CHECKSUM(NEWID())) % 100000 AS decimal(10,2)) / 100, 'demo row'
    FROM sys.all_objects a CROSS JOIN sys.all_objects b;
END;
GRANT ALTER ON SCHEMA::lab TO laravel_user;
GO
