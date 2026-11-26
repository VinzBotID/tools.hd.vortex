// api/hd.js — versi direct, tanpa upload ke pihak ketiga
// HANYA JALAN kalau API HD mendukung POST file langsung
const API = 'https://api.nexadev.my.id/tools/hd/';
const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0';
const MAX = 4 * 1024 * 1024;

function send(res, code, obj) {
  res.statusCode = code;
  res.setHeader('Content-Type', 'application/json; charset=utf-8');
  res.end(JSON.stringify(obj));
}

module.exports = async (req, res) => {
  try {
    if (req.method !== 'POST') return send(res, 405, { status: false, message: 'Gunakan POST.' });

    const chunks = [];
    let size = 0;
    for await (const c of req) {
      size += c.length;
      if (size > MAX) return send(res, 413, { status: false, message: 'Maks 4 MB.' });
      chunks.push(c);
    }
    const buf = Buffer.concat(chunks);
    if (!buf.length) return send(res, 400, { status: false, message: 'File kosong.' });

    const type = (req.headers['content-type'] || 'image/jpeg').split(';')[0];
    if (!type.startsWith('image/')) return send(res, 400, { status: false, message: 'Harus gambar.' });

    // Kirim file langsung ke API HD (asumsi API support multipart)
    const fd = new FormData();
    fd.append('file', new Blob([buf], { type }), 'foto.jpg');

    const r = await fetch(API, { method: 'POST', body: fd, headers: { 'User-Agent': UA } });
    const body = await r.text();
    if (!body) return send(res, 502, { status: false, message: 'API HD tidak merespons.' });

    // Coba parse JSON (kalau API balikin JSON berisi URL hasil)
    try {
      const json = JSON.parse(body);
      return send(res, 200, json);
    } catch (e) {
      // Kalau API balikin binary langsung, kita teruskan sebagai base64
      const b64 = Buffer.from(body, 'binary').toString('base64');
      return send(res, 200, { status: true, result: { image_base64: b64, mime: r.headers.get('content-type') || 'image/jpeg' } });
    }
  } catch (e) {
    return send(res, 500, { status: false, message: 'Error: ' + (e && e.message) });
  }
};
