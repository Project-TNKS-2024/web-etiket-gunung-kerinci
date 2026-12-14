# QR pos TNKS

Setiap file PNG berisi teks `TNKS_CHECKPOINT:` diikuti nama file tanpa `.png`. Contohnya `KERSIK-PINTU-RIMBA.png` berisi `TNKS_CHECKPOINT:KERSIK-PINTU-RIMBA`. Pilih gambar sesuai jalur dan pos ketika memasukkan QR ke Google Form.

Sebelum pembaruan, sinkronkan antrean APK lama. Backup database production. Setelah kode backend dipasang, jalankan `php artisan checkpoint:update-qr` untuk melihat perubahan dan konflik; periksa daftar pos terhadap data lapangan. Jika sesuai, jalankan `php artisan checkpoint:update-qr --apply`. Perintah berhenti jika gate atau pos tidak unik/tidak ditemukan, atau jika kode tujuan sudah dipakai pos lain. Perintah tidak menghapus data. Seeder biasa mempertahankan nilai QR yang sudah ada dan bukan cara untuk memperbaruinya.

Pasang APK baru dan buka pelacakan dalam keadaan online agar data pos terbaru tersimpan sebelum offline. Ganti QR pada formulir setelah database diperbarui. QR/APK lama tidak kompatibel setelah perubahan. Antrean QR lama tanpa nilai QR tidak dikirim sebagai QR baru; sinkronkan sebelum memperbarui APK.
