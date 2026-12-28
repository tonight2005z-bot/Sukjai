const CACHE_NAME = 'sukjai-klaibaan-v1';

self.addEventListener('install', (event) => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (event) => {
  // ส่งผ่านคำขอไปยังเซิร์ฟเวอร์โดยตรงเพื่อให้ข้อมูลคิวเป็นปัจจุบันเสมอ
  event.respondWith(fetch(event.request));
});
