<?php
/**
 * WebSocket Chat Server en PHP puro (RFC 6455) - Puerto 9000
 * - Requiere extension sockets: habilitar "extension=sockets" en php.ini
 * - Ejecutar: php -q server.php
 */

set_time_limit(0);
error_reporting(E_ALL);

$host = "0.0.0.0";
$port = 9000;

$master = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
if ($master === false) {
    die("Error socket_create: " . socket_strerror(socket_last_error()) . PHP_EOL);
}

socket_set_option($master, SOL_SOCKET, SO_REUSEADDR, 1);
if (!socket_bind($master, $host, $port)) {
    die("Error socket_bind: " . socket_strerror(socket_last_error($master)) . PHP_EOL);
}

if (!socket_listen($master, 20)) {
    die("Error socket_listen: " . socket_strerror(socket_last_error($master)) . PHP_EOL);
}

echo "WebSocket server escuchando en ws://{$host}:{$port}" . PHP_EOL;

$clients = [];         // sockets de clientes
$handshaken = [];      // socketId => bool
$userInfo = [];        // socketId => ['addr'=>ip, 'port'=>port]

function doHandshake($socket, $headers) {
    // Parse headers
    $lines = preg_split("/\r\n/", $headers);
    $key = "";
    foreach ($lines as $line) {
        if (stripos($line, "Sec-WebSocket-Key:") !== false) {
            $parts = explode(":", $line, 2);
            $key = trim($parts[1]);
            break;
        }
    }
    if ($key === "") {
        return false;
    }
    $magic = "258EAFA5-E914-47DA-95CA-C5AB0DC85B11";
    $accept = base64_encode(sha1($key . $magic, true));

    $upgrade  = "HTTP/1.1 101 Switching Protocols\r\n";
    $upgrade .= "Upgrade: websocket\r\n";
    $upgrade .= "Connection: Upgrade\r\n";
    $upgrade .= "Sec-WebSocket-Accept: $accept\r\n\r\n";

    socket_write($socket, $upgrade, strlen($upgrade));
    return true;
}

function encodeFrame($payload, $type = 'text', $masked = false) {
    $frameHead = [];
    $payloadLength = strlen($payload);

    $frameHead[0] = 0x81; // FIN + opcode text

    if ($payloadLength <= 125) {
        $frameHead[1] = $masked ? $payloadLength | 0x80 : $payloadLength;
    } elseif ($payloadLength <= 65535) {
        $frameHead[1] = $masked ? 126 | 0x80 : 126;
        $frameHead[2] = ($payloadLength >> 8) & 255;
        $frameHead[3] = $payloadLength & 255;
    } else {
        $frameHead[1] = $masked ? 127 | 0x80 : 127;
        for ($i = 7; $i >= 0; $i--) {
            $frameHead[$i + 2] = ($payloadLength >> (8 * $i)) & 255;
        }
    }

    foreach ($frameHead as &$b) {
        $b = chr($b);
    }

    $frame = implode('', $frameHead);

    if ($masked) {
        $mask = "";
        for ($i = 0; $i < 4; $i++) {
            $mask .= chr(rand(0, 255));
        }
        $frame .= $mask;
        for ($i = 0; $i < $payloadLength; $i++) {
            $frame .= $payload[$i] ^ $mask[$i % 4];
        }
    } else {
        $frame .= $payload;
    }

    return $frame;
}

function decodeFrame($data) {
    $bytes = ord($data[1]) & 127;
    $mask = '';
    $payload = '';
    $offset = 2;

    if ($bytes === 126) {
        $bytes = (ord($data[2]) << 8) + ord($data[3]);
        $offset = 4;
    } elseif ($bytes === 127) {
        $bytes = 0;
        for ($i = 0; $i < 8; $i++) {
            $bytes = ($bytes << 8) + ord($data[$i + 2]);
        }
        $offset = 10;
    }

    $masked = (ord($data[1]) & 0x80) === 0x80;
    if ($masked) {
        $mask = substr($data, $offset, 4);
        $offset += 4;
    }

    $payload = substr($data, $offset, $bytes);
    if ($masked) {
        $unmaskedPayload = '';
        for ($i = 0; $i < $bytes; $i++) {
            $unmaskedPayload .= $payload[$i] ^ $mask[$i % 4];
        }
        return $unmaskedPayload;
    }
    return $payload;
}

function broadcast($clients, $fromSocket, $message) {
    $frame = encodeFrame($message, 'text', false);
    foreach ($clients as $client) {
        if ($client !== $fromSocket) {
            @socket_write($client, $frame, strlen($frame));
        }
    }
}

while (true) {
    $read = $clients;
    $read[] = $master;
    $write = null;
    $except = null;

    $numChanged = @socket_select($read, $write, $except, 1);

    if ($numChanged === false) {
        // evitar salida por E_WARNING en Windows al no haber sockets listos
        continue;
    }

    // Nueva conexión
    if (in_array($master, $read, true)) {
        $client = @socket_accept($master);
        if ($client !== false) {
            $clients[] = $client;
            $handshaken[(int)$client] = false;
            @socket_getpeername($client, $addr, $cport);
            $userInfo[(int)$client] = ['addr' => $addr ?? 'unknown', 'port' => $cport ?? 0];
            echo "Cliente conectado: " . $userInfo[(int)$client]['addr'] . PHP_EOL;
        }
        // quitar master del conjunto leído
        $masterIndex = array_search($master, $read, true);
        unset($read[$masterIndex]);
    }

    // Datos de clientes
    foreach ($read as $socket) {
        $bytes = @socket_recv($socket, $buffer, 2048, 0);
        if ($bytes === false) {
            // Error o desconexión
            $id = (int)$socket;
            echo "Error/Desconexión, cerrando socket $id" . PHP_EOL;
            @socket_close($socket);
            $idx = array_search($socket, $clients, true);
            if ($idx !== false) unset($clients[$idx]);
            unset($handshaken[$id], $userInfo[$id]);
            continue;
        }
        if ($bytes === 0) {
            // Cierre limpio del cliente
            $id = (int)$socket;
            echo "Cliente desconectado: $id" . PHP_EOL;
            @socket_close($socket);
            $idx = array_search($socket, $clients, true);
            if ($idx !== false) unset($clients[$idx]);
            unset($handshaken[$id], $userInfo[$id]);
            continue;
        }

        $id = (int)$socket;
        if (!$handshaken[$id]) {
            // Realizar handshake
            $ok = doHandshake($socket, $buffer);
            if ($ok) {
                $handshaken[$id] = true;
                $welcome = json_encode([
                    "type" => "system",
                    "message" => "Conectado al servidor WebSocket",
                    "time" => date("H:i:s")
                ], JSON_UNESCAPED_UNICODE);
                @socket_write($socket, encodeFrame($welcome), strlen(encodeFrame($welcome)));
            } else {
                // Falla handshake: cerrar
                @socket_close($socket);
                $idx = array_search($socket, $clients, true);
                if ($idx !== false) unset($clients[$idx]);
                unset($handshaken[$id], $userInfo[$id]);
            }
            continue;
        }

        // Mensaje de un cliente ya handshaken
        $msg = decodeFrame($buffer);
        // Esperamos JSON: {"nick":"Nombre","message":"texto"}
        $payload = json_decode($msg, true);
        if (is_array($payload) && isset($payload["message"])) {
            $nick = isset($payload["nick"]) ? trim($payload["nick"]) : "Anon";
            $text = trim((string)$payload["message"]);
            if ($nick === "") $nick = "Anon";
            if ($text !== "") {
                $out = json_encode([
                    "type" => "chat",
                    "nick" => $nick,
                    "message" => $text,
                    "time" => date("H:i:s")
                ], JSON_UNESCAPED_UNICODE);
                broadcast($clients, $socket, $out);
                // También devolver eco al remitente
                @socket_write($socket, encodeFrame($out), strlen(encodeFrame($out)));
                echo "[{$nick}] $text" . PHP_EOL;
            }
        } else {
            // Mensaje no JSON: reenviar como texto plano
            $out = json_encode([
                "type" => "chat",
                "nick" => "Anon",
                "message" => (string)$msg,
                "time" => date("H:i:s")
            ], JSON_UNESCAPED_UNICODE);
            broadcast($clients, $socket, $out);
            @socket_write($socket, encodeFrame($out), strlen(encodeFrame($out)));
            echo "[Anon] $msg" . PHP_EOL;
        }
    }
}
