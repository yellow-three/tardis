# docs/plans

İş planları, tasarım notları ve karar taslakları burada yaşar ve commit'lenir.

- Dosya adı: `YYYY-MM-DD-konu.md` (ör. `2026-12-02-vite-plugin.md`).
- İlk satır durumdur: `Durum: taslak | kabul edildi | uygulandı | reddedildi` ve ilgili backlog maddesi (`R63`).
- Backlog satırı plana bu klasördeki yoluyla bağlanır; plan bitince silinmez, durumu güncellenir.
- `docs/` paketin dağıtım arşivine girmez (`.gitattributes` → `export-ignore`).

Neden: 2026-12-01'de gitignore'lu `.omo/plans/` altındaki beş plan (R9, R12, R13, R14, R16) hiç commit edilmediği için kayboldu. Silen işlem: 2026-11-27'de omo'yu kaldıran bir opencode oturumu proje kökündeki `.omo/`'yu da sildi.
