<?php
require_once __DIR__ . '/database-config.php';
// Définir le fuseau horaire
date_default_timezone_set('Europe/Paris');

// Configuration du serveur WebSocket
$host = DB_HOST; // Écoute sur toutes les interfaces
$port = 8080;      // Port pour le WebSocket

// Initialisation des variables
$socket = null;
$clients = [];
$admins = [];
$users = [];

// Création du socket
$socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
socket_set_option($socket, SOL_SOCKET, SO_REUSEADDR, 1);
socket_bind($socket, $host, $port);
socket_listen($socket);

// Ajouter le socket principal à la liste des sockets à surveiller
$read = [$socket];

echo "Serveur WebSocket démarré sur $host:$port\n";

// Boucle principale du serveur
while (true) {
    $changed = $read;
    $write = $except = null;
    
    // Surveiller les sockets pour des changements
    if (socket_select($changed, $write, $except, 0) < 1) {
        continue;
    }
    
    // Vérifier si une nouvelle connexion est arrivée
    if (in_array($socket, $changed)) {
        // Accepter la nouvelle connexion
        $client = socket_accept($socket);
        $read[] = $client;
        
        // Envoyer un message de bienvenue au client
        $headers = socket_read($client, 1024);
        performHandshake($client, $headers);
        
        // Retirer le socket principal de la liste des sockets modifiés
        $key = array_search($socket, $changed);
        unset($changed[$key]);
    }
    
    // Traiter les messages des clients connectés
    foreach ($changed as $client) {
        // Lire les données du client
        $data = socket_read($client, 1024);
        
        // Si le client s'est déconnecté
        if ($data === false) {
            // Supprimer le client de la liste des sockets à surveiller
            $key = array_search($client, $read);
            unset($read[$key]);
            
            // Supprimer le client de la liste des clients
            foreach ($clients as $clientKey => $clientInfo) {
                if ($clientInfo['socket'] == $client) {
                    unset($clients[$clientKey]);
                    break;
                }
            }
            
            // Fermer le socket
            socket_close($client);
            continue;
        }
        
        // Décoder le message
        $decodedData = decodeData($data);
        
        // Si le message est vide, passer au client suivant
        if (empty($decodedData)) {
            continue;
        }
        
        // Traiter le message
        processMessage($decodedData, $client);
    }
}

// Fermer le socket principal
socket_close($socket);

// Fonction pour effectuer le handshake WebSocket
function performHandshake($client, $headers) {
    if (preg_match('/Sec-WebSocket-Key: (.*)\r\n/', $headers, $matches)) {
        $key = $matches[1];
        $acceptKey = base64_encode(sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
        
        $headers = "HTTP/1.1 101 Switching Protocols\r\n";
        $headers .= "Upgrade: websocket\r\n";
        $headers .= "Connection: Upgrade\r\n";
        $headers .= "Sec-WebSocket-Accept: $acceptKey\r\n\r\n";
        
        socket_write($client, $headers, strlen($headers));
        return true;
    }
    return false;
}

// Fonction pour décoder les données WebSocket
function decodeData($data) {
    if (empty($data)) {
        return '';
    }
    
    $length = ord($data[1]) & 127;
    
    if ($length == 126) {
        $masks = substr($data, 4, 4);
        $data = substr($data, 8);
    } elseif ($length == 127) {
        $masks = substr($data, 10, 4);
        $data = substr($data, 14);
    } else {
        $masks = substr($data, 2, 4);
        $data = substr($data, 6);
    }
    
    $text = '';
    for ($i = 0; $i < strlen($data); ++$i) {
        $text .= $data[$i] ^ $masks[$i % 4];
    }
    
    return $text;
}

// Fonction pour encoder les données WebSocket
function encodeData($text) {
    $b1 = 0x80 | (0x1 & 0x0f);
    $length = strlen($text);
    
    if ($length <= 125) {
        $header = pack('CC', $b1, $length);
    } elseif ($length < 65536) {
        $header = pack('CCn', $b1, 126, $length);
    } else {
        $header = pack('CCNN', $b1, 127, 0, $length);
    }
    
    return $header . $text;
}

// Fonction pour envoyer un message à un client
function sendMessage($client, $message) {
    $encodedMessage = encodeData($message);
    socket_write($client, $encodedMessage, strlen($encodedMessage));
}

// Fonction pour traiter les messages reçus
function processMessage($data, $client) {
    global $clients, $admins, $users;
    
    // Décoder le message JSON
    $message = json_decode($data, true);
    
    // Vérifier si le message est valide
    if (!isset($message['type'])) {
        return;
    }
    
    // Traiter le message selon son type
    switch ($message['type']) {
        case 'register':
            // Enregistrer un nouveau client
            $userId = $message['userId'];
            $role = $message['role']; // 1 = admin, 2 = client
            
            $clients[] = [
                'socket' => $client,
                'userId' => $userId,
                'role' => $role
            ];
            
            // Ajouter à la liste des admins ou des utilisateurs
            if ($role == 1) {
                $admins[$userId] = $client;
            } else {
                $users[$userId] = $client;
            }
            
            // Confirmer l'enregistrement
            sendMessage($client, json_encode([
                'type' => 'register_confirm',
                'userId' => $userId
            ]));
            break;
            
        case 'message':
            // Envoyer un message
            $fromId = $message['fromId'];
            $toId = $message['toId'];
            $reclamationId = $message['reclamationId'];
            $content = $message['content'];
            $fileId = isset($message['fileId']) ? $message['fileId'] : null;
            $date = date('Y-m-d');
            $time = date('H:i:s');
            
            // Sauvegarder le message dans la base de données
            $messageId = saveMessageToDatabase($fromId, $reclamationId, $content, $fileId);
            
            // Préparer le message à envoyer
            $messageToSend = [
                'type' => 'message',
                'fromId' => $fromId,
                'reclamationId' => $reclamationId,
                'content' => $content,
                'date' => $date,
                'time' => $time,
                'messageId' => $messageId
            ];
            
            // Ajouter les informations du fichier si présent
            if ($fileId) {
                $fileInfo = getFileInfo($fileId);
                if ($fileInfo) {
                    $messageToSend['file'] = $fileInfo;
                }
            }
            
            // Envoyer le message au destinataire
            if (isset($admins[$toId])) {
                sendMessage($admins[$toId], json_encode($messageToSend));
            } elseif (isset($users[$toId])) {
                sendMessage($users[$toId], json_encode($messageToSend));
            }
            
            // Confirmer l'envoi au client
            sendMessage($client, json_encode([
                'type' => 'message_sent',
                'reclamationId' => $reclamationId,
                'content' => $content,
                'date' => $date,
                'time' => $time,
                'messageId' => $messageId,
                'file' => isset($messageToSend['file']) ? $messageToSend['file'] : null
            ]));
            break;
            
        case 'init_chat':
            // Initialiser un chat (admin uniquement)
            $adminId = $message['adminId'];
            $userId = $message['userId'];
            $reclamationId = $message['reclamationId'];
            $content = $message['content'];
            
            // Sauvegarder le message dans la base de données
            $messageId = saveMessageToDatabase($adminId, $reclamationId, $content);
            
            // Mettre à jour le statut de la réclamation
            updateReclamationStatus($reclamationId, 'en cours', $adminId);
            
            // Préparer le message à envoyer
            $messageToSend = [
                'type' => 'init_chat',
                'adminId' => $adminId,
                'reclamationId' => $reclamationId,
                'content' => $content,
                'date' => date('Y-m-d'),
                'time' => date('H:i:s'),
                'messageId' => $messageId
            ];
            
            // Envoyer le message au client
            if (isset($users[$userId])) {
                sendMessage($users[$userId], json_encode($messageToSend));
            }
            
            // Confirmer l'initialisation à l'admin
            sendMessage($client, json_encode([
                'type' => 'init_chat_confirm',
                'reclamationId' => $reclamationId
            ]));
            break;
            
        case 'mark_resolved':
            // Marquer une réclamation comme résolue
            $adminId = $message['adminId'];
            $reclamationId = $message['reclamationId'];
            $userId = $message['userId'];
            
            // Mettre à jour le statut de la réclamation
            updateReclamationStatus($reclamationId, 'resolue', $adminId);
            
            // Sauvegarder le message de résolution
            $content = "Réclamation marquée comme résolue par l'administrateur.";
            $messageId = saveMessageToDatabase($adminId, $reclamationId, $content);
            
            // Préparer le message à envoyer
            $messageToSend = [
                'type' => 'mark_resolved',
                'adminId' => $adminId,
                'reclamationId' => $reclamationId,
                'content' => $content,
                'date' => date('Y-m-d'),
                'time' => date('H:i:s'),
                'messageId' => $messageId
            ];
            
            // Envoyer le message au client
            if (isset($users[$userId])) {
                sendMessage($users[$userId], json_encode($messageToSend));
            }
            
            // Confirmer la résolution à l'admin
            sendMessage($client, json_encode([
                'type' => 'mark_resolved_confirm',
                'reclamationId' => $reclamationId
            ]));
            break;
    }
}

// Fonction pour sauvegarder un message dans la base de données
function saveMessageToDatabase($userId, $reclamationId, $content, $fileId = null) {
    // Connexion à la base de données
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
    
    if ($conn->connect_error) {
        return false;
    }
    
    // Préparer la requête
    if ($fileId) {
        $stmt = $conn->prepare("INSERT INTO message (id_utilisateur, id_reclamation, id_file, date, temps, contenue) VALUES (?, ?, ?, ?, ?, ?)");
        $date = date('Y-m-d');
        $time = date('H:i:s');
        
        $stmt->bind_param("iiisss", $userId, $reclamationId, $fileId, $date, $time, $content);
    } else {
        $stmt = $conn->prepare("INSERT INTO message (id_utilisateur, id_reclamation, date, temps, contenue) VALUES (?, ?, ?, ?, ?)");
        $date = date('Y-m-d');
        $time = date('H:i:s');
        
        $stmt->bind_param("iisss", $userId, $reclamationId, $date, $time, $content);
    }
    
    $result = $stmt->execute();
    $messageId = $result ? $conn->insert_id : false;
    
    $stmt->close();
    $conn->close();
    
    return $messageId;
}

// Fonction pour récupérer les informations d'un fichier
function getFileInfo($fileId) {
    // Connexion à la base de données
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
    
    if ($conn->connect_error) {
        return false;
    }
    
    // Préparer la requête
    $stmt = $conn->prepare("SELECT id_file, type, url FROM file WHERE id_file = ?");
    $stmt->bind_param("i", $fileId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $file = $result->fetch_assoc();
        $stmt->close();
        $conn->close();
        return $file;
    }
    
    $stmt->close();
    $conn->close();
    return false;
}

// Fonction pour mettre à jour le statut d'une réclamation
function updateReclamationStatus($reclamationId, $status, $adminId = null) {
    // Connexion à la base de données
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
    
    if ($conn->connect_error) {
        return false;
    }
    
    // Préparer la requête
    if ($adminId !== null) {
        $stmt = $conn->prepare("UPDATE reclamation SET satus = ?, id_admin = ? WHERE id_reclamation = ?");
        $stmt->bind_param("sii", $status, $adminId, $reclamationId);
    } else {
        $stmt = $conn->prepare("UPDATE reclamation SET satus = ? WHERE id_reclamation = ?");
        $stmt->bind_param("si", $status, $reclamationId);
    }
    
    $result = $stmt->execute();
    
    $stmt->close();
    $conn->close();
    
    return $result;
}
?>