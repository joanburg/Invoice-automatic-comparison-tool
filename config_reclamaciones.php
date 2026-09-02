<?php
// Credenciales SMTP de la cuenta desde la que salen las reclamaciones a las agencias.
// Tiene que ser una CONTRASEÑA DE APLICACIÓN de Google
// Esta versión del archivo no tiene la contraseña real

define('RECLAMACION_SMTP_HOST',     'smtp.gmail.com');
define('RECLAMACION_SMTP_PUERTO',   587);
define('RECLAMACION_SMTP_USUARIO',  'XXXXXXXXX@empresa.com');
define('RECLAMACION_SMTP_PASSWORD', 'XXXXXXXXXXXXXXXXXX');

define('RECLAMACION_REMITENTE_EMAIL',  'XXXXXXXXXX@empresa.com');
define('RECLAMACION_REMITENTE_NOMBRE', 'Empresa - Facturación');

define('RECLAMACION_COPIA_EMAIL', 'XXXXXXXXXX@empresa.com');
