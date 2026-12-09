/**
 * JotnoHealthcare Local WebRTC Signaling Server (WebSocket)
 * Handles room join/leave, SDP offer/answer relay, ICE candidate relay, and in-call chat
 * completely locally without any paid or external signaling API.
 */
const http = require('http');
const { WebSocketServer } = require('ws');

const PORT = parseInt(process.env.SIGNALING_PORT || '8081', 10);

// roomId -> Map<clientId, { ws, user }>
const rooms = new Map();

const server = http.createServer((req, res) => {
  res.setHeader('Access-Control-Allow-Origin', '*');
  if (req.url === '/health') {
    res.writeHead(200, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify({
      status: 'ok',
      service: 'JotnoHealthcare Local WebRTC Signaling Server',
      active_rooms: rooms.size,
      timestamp: new Date().toISOString(),
    }));
    return;
  }
  res.writeHead(404);
  res.end('Not Found');
});

const wss = new WebSocketServer({ server });

function broadcastToRoom(roomId, senderId, payload) {
  const room = rooms.get(roomId);
  if (!room) return;
  const serialized = JSON.stringify(payload);
  for (const [cid, entry] of room.entries()) {
    if (cid !== senderId && entry.ws.readyState === 1) {
      entry.ws.send(serialized);
    }
  }
}

wss.on('connection', (ws) => {
  const clientId = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
  let currentRoom = null;
  let currentUser = { name: 'Participant', role: 'guest' };

  ws.on('message', (raw) => {
    let msg;
    try {
      msg = JSON.parse(raw.toString());
    } catch {
      return;
    }

    if (msg.type === 'join') {
      const roomId = String(msg.roomId || '').trim();
      if (!roomId) return;

      currentRoom = roomId;
      currentUser = {
        id: msg.userId || clientId,
        name: msg.userName || 'Participant',
        role: msg.userRole || 'guest',
      };

      if (!rooms.has(roomId)) {
        rooms.set(roomId, new Map());
      }
      const room = rooms.get(roomId);

      // Tell joining client about existing peers
      const existingPeers = [];
      for (const [cid, entry] of room.entries()) {
        existingPeers.push({ clientId: cid, user: entry.user });
      }

      room.set(clientId, { ws, user: currentUser });

      ws.send(JSON.stringify({
        type: 'joined',
        clientId,
        roomId,
        peers: existingPeers,
      }));

      // Notify existing peers
      broadcastToRoom(roomId, clientId, {
        type: 'peer-joined',
        clientId,
        user: currentUser,
      });
      return;
    }

    if (!currentRoom) return;

    if (['offer', 'answer', 'ice-candidate'].includes(msg.type)) {
      const room = rooms.get(currentRoom);
      if (!room) return;
      const targetId = msg.targetId;
      const forward = {
        type: msg.type,
        fromId: clientId,
        user: currentUser,
        payload: msg.payload,
      };
      if (targetId && room.has(targetId)) {
        const target = room.get(targetId);
        if (target.ws.readyState === 1) {
          target.ws.send(JSON.stringify(forward));
        }
      } else {
        broadcastToRoom(currentRoom, clientId, forward);
      }
      return;
    }

    if (msg.type === 'chat') {
      broadcastToRoom(currentRoom, clientId, {
        type: 'chat',
        fromId: clientId,
        user: currentUser,
        text: String(msg.text || '').slice(0, 1000),
        timestamp: new Date().toISOString(),
      });
      return;
    }

    if (msg.type === 'leave') {
      cleanup();
    }
  });

  function cleanup() {
    if (!currentRoom) return;
    const room = rooms.get(currentRoom);
    if (room) {
      room.delete(clientId);
      broadcastToRoom(currentRoom, clientId, {
        type: 'peer-left',
        clientId,
        user: currentUser,
      });
      if (room.size === 0) {
        rooms.delete(currentRoom);
      }
    }
    currentRoom = null;
  }

  ws.on('close', cleanup);
  ws.on('error', cleanup);
});

server.listen(PORT, '127.0.0.1', () => {
  console.log(`JotnoHealthcare WebRTC Signaling Server listening on ws://127.0.0.1:${PORT}`);
});
