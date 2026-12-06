const http = require('node:http');

http.createServer((req, res) => {
  if (req.method !== 'POST' || req.url.split('?')[0] !== '/api/v1/sync/events') {
    res.writeHead(501, { 'Content-Type': 'application/json' });
    return res.end(JSON.stringify({ message: 'Outside this simulation contract' }));
  }
  if (req.headers['x-simulation-response'] === 'drop') {
    return req.socket.destroy();
  }
  if (req.headers['x-simulation-response'] === 'invalid_ack') {
    res.writeHead(200, { 'Content-Type': 'application/json' });
    return res.end(JSON.stringify({ schema_version: 1, accepted: [] }));
  }
  res.writeHead(503, { 'Content-Type': 'application/json' });
  res.end(JSON.stringify({ message: 'Simulated unavailable replica' }));
}).listen(process.env.PORT);
