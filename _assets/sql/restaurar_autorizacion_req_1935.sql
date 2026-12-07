/* Restaura la autorización de Tesorería (permiso 68) de la requisición 1935,
   borrada al quitar FF-1515 y FF-1538 (reset_authorizations hacía DELETE físico).

   USO (en TG):
     1) Corre TODO el script tal cual: solo muestra la evidencia, NO escribe nada.
     2) Pon @user_id (Id de TG.dbo.Usuario de quien siempre autoriza) y, si quieres,
        @fecha (si se deja NULL toma la fecha más antigua de authorized_at de las facturas).
     3) Vuelve a correrlo: inserta la autorización (si no existe ya) y deja un
        movimiento RESTORE_AUTH en PaymentRequestAuditLog para que quede constancia
        de que fue una restauración manual, no una autorización original.

   Solo se restaura el nivel 68 (Tesorería): es el único que exige hoy
   PaymentRequestAuthorizationsModel::AUTHORIZATION_SEQUENCE. */
USE [TG];
GO

DECLARE @req     INT      = 1935;
DECLARE @user_id INT      = NULL;   -- <-- Id del usuario que autoriza
DECLARE @fecha   DATETIME = NULL;   -- <-- opcional

-- Evidencia: facturas (las eliminadas conservan sus datos de autorización)
SELECT id, folio, status, paid_amount, authorized_amount, payment_authorized,
       authorized_by, authorized_at, is_deleted
FROM dbo.payment_request_invoices WHERE payment_request_id = @req;

-- Autorizaciones que quedan hoy
SELECT * FROM dbo.payment_request_authorizations WHERE payment_request_id = @req;

-- Usuario(s) que autorizaron las facturas, para confirmar @user_id
SELECT DISTINCT i.authorized_by, u.Nombre
FROM dbo.payment_request_invoices i
LEFT JOIN dbo.Usuario u ON u.Id = i.authorized_by
WHERE i.payment_request_id = @req AND i.authorized_by IS NOT NULL;

IF @user_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM dbo.payment_request_authorizations
                   WHERE payment_request_id = @req AND permission_number = 68)
BEGIN
    DECLARE @f DATETIME = COALESCE(@fecha,
        (SELECT MIN(authorized_at) FROM dbo.payment_request_invoices
          WHERE payment_request_id = @req AND authorized_at IS NOT NULL),
        GETDATE());

    BEGIN TRAN;
    INSERT INTO dbo.payment_request_authorizations
        (payment_request_id, staff_user_id, permission_number, authorization_date)
    VALUES (@req, @user_id, 68, @f);

    INSERT INTO dbo.PaymentRequestAuditLog
        (PaymentRequestId, Operacion, UsuarioAplicativo, UsuarioNombre, DatosNuevos)
    VALUES (@req, 'RESTORE_AUTH', @user_id, (SELECT Nombre FROM dbo.Usuario WHERE Id = @user_id),
            CONCAT('{"motivo":"Restauracion manual tras reinicio por quitar FF-1515 y FF-1538","permission_number":68,"staff_user_id":',
                   @user_id, ',"authorization_date":"', CONVERT(VARCHAR(19), @f, 120), '"}'));
    COMMIT;

    SELECT * FROM dbo.payment_request_authorizations WHERE payment_request_id = @req;
END
GO
