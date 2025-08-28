# WebSocket Chat (PHP + JS) con Nick

Chat en tiempo real usando un servidor WebSocket en **PHP puro** (sin librerías externas) y un cliente **HTML + JavaScript**.
Incluye soporte para **Nick**: cada mensaje se muestra como `Nick: Mensaje` en todas las pestañas conectadas.

## Estructura
```
websocket_chat_nick/
├─ server.php          # Servidor WebSocket en PHP (puerto 9000)
├─ index.html          # Cliente HTML
├─ client.js           # Lógica del cliente
└─ start_server.bat    # (Windows/XAMPP) Ejecutar servidor
```

## Requisitos
- PHP 7+ u 8+ con extensión `sockets` habilitada.
  - En `php.ini`, descomentar (o agregar):
    ```ini
    extension=sockets
    ```
- (Opcional) XAMPP/WAMP para servir `index.html` si lo deseas desde `http://localhost`.

## Ejecución
1. **Iniciar el servidor WebSocket** (escucha en `ws://localhost:9000`):
   - Windows (XAMPP): doble clic en `start_server.bat`, o en consola:
     ```bash
     php -q server.php
     ```
   - Linux/Mac:
     ```bash
     php -q server.php
     ```

2. **Abrir el cliente**:
   - Abre `index.html` directamente con el navegador (**archivo local**) o colócalo en tu servidor web (por ejemplo, `C:\xampp\htdocs\websocket_chat_nick\index.html` y abre `http://localhost/websocket_chat_nick/index.html`).

> **Importante:** si servís `index.html` bajo **HTTPS**, el navegador puede bloquear `ws://` (no seguro). Usá la página por **HTTP** durante las pruebas o configurá un proxy para `wss://`.

## Cómo funciona el Nick
- En el cliente, ingresás tu **Nick** y el **Mensaje**.
- El cliente envía un JSON: `{ "nick": "TuNick", "message": "texto..." }`.
- El servidor reenvía ese contenido a **todos los clientes conectados**.
- En pantalla se ve: `TuNick: texto...` con hora local.

## Subir a GitHub
1. Crear repo y subir el contenido de esta carpeta.
2. Recomendado incluir este README para que el docente pueda ejecutar rápido.

---

**Creado:** 2025-08-28
