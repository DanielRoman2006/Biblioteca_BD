
<?php
session_start();
include 'conexion.php';

$mensaje_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = trim($_POST['usuario'] ?? '');
    $clave = trim($_POST['password'] ?? '');

    if ($usuario === '' || $clave === '') {
        $mensaje_error = '❌ Por favor llena todos los campos';
    } else {
        $stmt = $enlace->prepare("SELECT * FROM empleados WHERE usuario = ?");
        $stmt->bind_param("s", $usuario);
        $stmt->execute();
        $resultado = $stmt->get_result();

        if ($resultado && $resultado->num_rows === 1) {
            $datos = $resultado->fetch_assoc();

            if ($datos['estado'] === 'Bloqueado') {
                $mensaje_error = '❌ Tu cuenta está bloqueada. Contacta al administrador.';
            } elseif ($datos['estado'] === 'Activo' && password_verify($clave, $datos['contraseña'])) {
                $_SESSION['id'] = $datos['id'];
                $_SESSION['nombre'] = $datos['nombre_completo'];
                $_SESSION['rol'] = $datos['rol'];

                if ($datos['rol'] === 'Administrador') {
                    header("Location: menuadmin.php");
                } else {
                    header("Location: comienzo.php");
                }
                exit();
            } else {
                $mensaje_error = '❌ Contraseña incorrecta';
            }
        } else {
            $mensaje_error = '❌ Usuario no encontrado';
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Iniciar Sesión</title>
    <link rel="stylesheet" href="estilo.css">
    <style>
        body { background: #f0f8ff; font-family: 'Poppins', sans-serif; }
        .login-box { max-width: 400px; margin: 80px auto; background: #fff3e0; padding: 30px 30px 20px 30px; border-radius: 10px; box-shadow: 0 2px 10px #ccc; }
        h2 { color: #d35400; text-align: center; }
        label { display: block; margin-top: 15px; color: #d35400; }
        input[type=text], input[type=password] { width: 100%; padding: 8px; margin-top: 5px; border-radius: 5px; border: 1px solid #ccc; }
        button { width: 100%; margin-top: 20px; background: #67aee8; color: #fff; border: none; padding: 10px; border-radius: 7px; font-size: 16px; cursor: pointer; }
        button:hover { background: #4c94d4; }
        .error-msg { color: #f55; text-align: center; margin-bottom: 10px; background: none !important; box-shadow: none !important; border: none !important; }
    </style>
</head>
<body>
    <div class="login-box">
        <h2>Iniciar Sesión</h2>
        <?php if (!empty($mensaje_error)) { echo "<div class='error-msg'>$mensaje_error</div>"; } ?>
        <form method="POST" autocomplete="off">
            <label for="usuario">Usuario</label>
            <input type="text" name="usuario" id="usuario" required>
            <label for="password">Contraseña</label>
            <input type="password" name="password" id="password" required>
            <button type="submit">Ingresar</button>
        </form>
    </div>
</body>
</html>
