-- Phase 5 lab objects. Run as the SQL admin (Windows auth). Safe to re-run.
USE [$(DB)];
GO
IF SCHEMA_ID('lab') IS NULL EXEC('CREATE SCHEMA lab');
GO
IF OBJECT_ID('lab.EdgeCases') IS NULL
CREATE TABLE lab.EdgeCases (
    id        int IDENTITY(1,1) PRIMARY KEY,
    guid      uniqueidentifier NOT NULL DEFAULT NEWID(),
    dt        datetime NULL,
    dt2       datetime2(7) NULL,
    amount    decimal(18,4) NULL,
    big       bigint NULL,
    flag      bit NULL,
    note      nvarchar(100) NULL
);
GO
CREATE OR ALTER PROCEDURE lab.GetProductsByPrice @Min money, @Max money
AS
BEGIN
    SET NOCOUNT ON;
    SELECT ProductID, Name, ListPrice FROM SalesLT.Product
    WHERE ListPrice BETWEEN @Min AND @Max ORDER BY ListPrice, ProductID;
END
GO
CREATE OR ALTER PROCEDURE lab.CountProductsInCategory @CategoryID int, @Total int OUTPUT
AS
BEGIN
    SET NOCOUNT ON;
    SELECT @Total = COUNT(*) FROM SalesLT.Product WHERE ProductCategoryID = @CategoryID;
    RETURN 7;
END
GO
CREATE OR ALTER PROCEDURE lab.MultiResult
AS
BEGIN
    SET NOCOUNT ON;
    SELECT TOP 3 ProductID, Name FROM SalesLT.Product ORDER BY ProductID;
    SELECT TOP 2 CustomerID, LastName FROM SalesLT.Customer ORDER BY CustomerID;
END
GO
GRANT SELECT, INSERT, UPDATE, DELETE ON SCHEMA::lab TO laravel_user;
GRANT EXECUTE ON SCHEMA::lab TO laravel_user;
GO
