// Vercel Serverless Function: /api/hd
//  GET  /api/hd?image=<url>   -> panggil API HD
//  POST /api/hd (body = file gambar mentah) -> titip ke tmpfiles.org, lalu panggil API HD
const API = 'https://api.nexadev.my.id/tools/hd/';
const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0';
const MAX = 4 * 1024 * 1024; // batas body Vercel ~4,5 MB

function send(res, code, obj) {
  res.statusCode = code;
  res.setHeader('Content-Type', 'application/json; charset=utf-8');
  res.end(JSON.stringify(obj));
}

module.exports = async (req, res) => {
  try {
    let imageUrl = (req.query && req.query.image) || '';

    if (req.method === 'POST') {
      const chunks = [];
      let size = 0;
      for await (const c of req) {
        size += c.length;
        if (size > MAX) return send(res, 413, { status: false, message: 'Ukuran foto maksimal 4 MB.' });
        chunks.push(c);
      }
      const buf = Buffer.concat(chunks);
      if (!buf.length) return send(res, 400, { status: false, message: 'File kosong.' });

      const type = (req.headers['content-type'] || 'image/jpeg').split(';')[0];
      if (!type.startsWith('image/')) return send(res, 400, { status: false, message: 'File harus berupa gambar.' });

      const ext = type.split('/')[1].replace('jpeg', 'jpg').replace(/[^a-z0-9]/gi, '') || 'jpg';

      // ===== Upload ke tmpfiles.org =====
      const fd = new FormData();
      fd.append('file', new Blob([buf], { type }), 'foto.' + ext);

      const up = await fetch('https://tmpfiles.org/api/v1/upload', {
        method: 'POST',
        body: fd,
        headers: { 'User-Agent': UA }
      });
      const text = (await up.text()).trim();

      let jsonUp;
      try { jsonUp = JSON.parse(text); } catch (e) { /* bukan JSON */ }

      // tmpfiles balikin JSON: { status: "success", data: { url: "http://tmpfiles.org/..." } }
      if (jsonUp && jsonUp.status === 'success' && jsonUp.data && jsonUp.data.url) {
        // Ubah ke link direct download dengan menambahkan /dl/ di path
        imageUrl = jsonUp.data.url.replace('tmpfiles.org/', 'tmpfiles.org/dl/');
      } else {
        return send(res, 502, { status: false, message: 'tmpfiles.org menolak file: ' + text.slice(0, 150) });
      }
    }

    if (!/^https?:\/\//i.test(imageUrl)) return send(res, 400, { status: false, message: 'Link gambar tidak valid.' });

    const r = await fetch(API + '?image=' + encodeURIComponent(imageUrl), { headers: { 'User-Agent': UA } });
    const body = await r.text();
    if (!body) return send(res, 502, { status: false, message: 'API HD tidak merespons (HTTP ' + r.status + ').' });

    let json;
    try { json = JSON.parse(body); }
    catch (e) { return send(res, 502, { status: false, message: 'Balasan API bukan JSON: ' + body.replace(/<[^>]*>/g, ' ').slice(0, 150) }); }

    return send(res, 200, json);
  } catch (e) {
    return send(res, 500, { status: false, message: 'Error server: ' + (e && e.message) });
  }
};
