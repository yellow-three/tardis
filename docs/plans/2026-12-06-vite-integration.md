Durum: karar verildi (2026-12-07) — C seçildi: rehber docs/CUSTOMIZATION.md'de; B (host-Vite modu) yapılmadı, istenirse ileride opt-in eklenebilir.

# Laravel Vite plugin entegrasyonu — tasarım notu (2026-12-06)

Backlog satırı R63 (`docs/backlog.md`, *1.1 yol haritası*; R13'ten devralındı): host'un kendi Vite'ı ve HMR'ı ne kazandırır, R56'nın iki config / IIFE kararına ters düşer mi? Sonra uygula ya da kapat. Eski `.omo` taslağı kayıp; bu not konuyu koddan yeniden kurar.

**Yöntem.** Kod bu depodan okundu ve doğrulandı. Laravel tarafının davranışı ana depodaki `vendor/laravel/framework/src/Illuminate/Foundation/Vite.php`'tan doğrulandı (bu depo kopyasında `vendor/` yok; ana depodan salt okunur okundu). `laravel/vite-plugin` npm paketi ne bu depoda ne de `vendor/`'da var; host tarafındaki davranışları burada doğrulanamadı (bkz. açık sorular).

## 1. Bugün nasıl çalışıyor

**İki ayrı derleme (R56 kararı).** `npm run build` iki Vite koşusu çalıştırır (`package.json:6-8`):

- `vite.config.js` yalnızca stili derler: `resources/css/app.css` → `resources/compiled/assets/app.css` (Tailwind 4 + daisyUI 5). Sınıf taraması paketin kendi kaynaklarına sınırlıdır: `source(none)` + `@source "../views"`, `@source "../js"`, `@source "../../src"` (`resources/css/app.css:5-8`). Tema derlemeye girmez (`@plugin "daisyui" { themes: false; }`, `resources/css/app.css:9-11`): temalar veridir, `ThemeManager` `[data-theme]` kurallarını çalışma zamanında yazar.
- `vite.js.config.js` çekirdek betiği klasik IIFE olarak derler (`resources/js/app.js` → `resources/compiled/assets/app.js`, `vite.js.config.js:10-17`). Gerekçe R56: betik Livewire Alpine'i başlatmadan önce çalışmalı, modül betiği ise ertelendiği için bu sırayı garanti edemez; çok girişli derleme de IIFE üretemez (`vite.config.js:5-9`). `emptyOutDir: false` iki koşunun birbirinin çıktısını silmesini önler.

**Sunum: hash'li rota, host'ta derleme adımı yok.** Çıktı `resources/compiled` olarak depoya commit edilir ve dağıtım arşivinde kalır (`.gitattributes`). `AssetManager::coreAssets()` iki dosyayı `Asset::file()` ile bildirir (`src/Assets/AssetManager.php:58-64`; betik `defer(false)`); etiketler içerik hash'li `tardis.assets` rotasıyla üretilir (`src/Assets/AssetManager.php:301-313`). Rota yalnızca kayıtlı varlıkları çözer, bilinmeyen hash 404'tür; yanıt bir yıllık `immutable` önbellek ve ETag taşır (`routes/admin.php:13-20`, `src/Http/Controllers/AssetController.php:18-34`). Hash dosya imzasıyla önbelleklenir; istek başına maliyet dosya başına bir `stat`'tır (`src/Assets/AssetHashes.php:9-17`). Yayınlanacak hiçbir şey yoktur: R56'nın varlık parçası yayınlama akışını kaldırdı (commit `180dbe8`, PR #58: "the publish tag is gone" — gerekçe bayat kopyalar ve yayınlama yapılmadan stilsiz kalan panel). CI commit edilen çıktının güncelliğini denetler (`.github/workflows/ci.yml:120-142`). Laravel'in `Vite` facade'ı ve manifest'i kullanılmaz (`docs/constraints.md:104`); tek kesişim noktası nonce: `AssetManager::nonce()` `Vite::cspNonce()`'a düşer (`src/Assets/AssetManager.php:345-356`).

**Geliştirme modu.** `npm run dev` paketin kendi dizininden çalışır; `vite-plugins/hot-file.js` `resources/hot`'a gerçek sunucu adresini yazar (`server.origin` / `server.https` / `server.host`; `TARDIS_VITE_URL` hepsini ezer, `vite-plugins/hot-file.js:59-75`). Dosya varken `AssetManager` stili ve betiği dev sunucusundan yükler: `@vite/client` + `<link>`, betik üretimdeki gibi klasik ve aynı noktada (`src/Assets/AssetManager.php:76-81, 171-178`). CSS sıcak yenilenir; betik klasik yüklendiği için HMR güncellemesi almaz, değişiklik sayfa yenilendiğinde gelir. Geliştirme ve üretim aynı davranışı korur — R56'ın "Vite: tek davranış" kararı (`docs/backlog.md`, R56 kararları, *Vite: tek davranış* satırı).

**Host bugün Tardis'i kendi Vite derlemesine katabilir mi? Kayıtlı bir yol yok.** `docs/CUSTOMIZATION.md` ve README'de yöntem yok (`@source` yalnızca backlog satırlarında geçiyor). Host'un elindekiler: tema verisi (Settings `appearance` + `themes.json`), `appearance.custom_css`, `tardis.assets.css|js` (URL listesi, çekirdekten sonra yüklenir, `src/Assets/AssetManager.php:110-113`) ve plugin varlıkları (`Asset::file()`; `stubs/plugin/vite.config.stub` bu modelin örneği). Paket CSS'i yalnızca paket dizinini taradığı için, host'un yayınlayıp değiştirdiği view'lara koyduğu yeni yardımcı sınıflar derlenmiş paket CSS'inde yoktur (`docs/constraints.md:106`). HMR yalnızca paketin kaynağından çalışan geliştiricide vardır; composer kurulumunda yoktur.

## 2. Seçenekler

### A — Bugünkü yapı kalır

Kazanç: sıfır ek maliyet; "host'ta Node gerekmez" sözü (`docs/constraints.md:93`), tek sunum yolu, tek test yüzeyi, CI denetimi aynen çalışır. Maliyet: derin stil uyarlaması yapan host'un boşluğu kalır (yukarıdaki son paragraf).

### B — Opt-in `laravel-vite-plugin` modu

Host, Tardis'in CSS girişini (`vendor/yellow-three/tardis/resources/css/app.css`) kendi Vite derlemesine ekler; Tardis bir config anahtarıyla (ör. `tardis.assets.mode = 'vite'`) çekirdek CSS etiketini yazmayı bırakır ve `@vite` çıktısını kendi sırasına koyar. Laravel tarafı bunu destekler: `@vite` hot modda `@vite/client` + girişleri hot dosyasındaki dev sunucu adresinden yükler (`Vite.php:384-396`; hot dosyası `public/hot`, `Vite.php:237-240`), derleme modunda `public/build/manifest.json`'dan okur (`Vite.php:49, 56, 968-992`).

**JS girişi `@vite`'a verilemez**: Laravel her script etiketine `type="module"` yazar (`Vite.php:781-789`) ve modül betiği ertelenir — R56'ın "Alpine'den önce" sırası bozulur. İki yol kalır: JS hash rotasında kalır (sayfada iki sistem) ya da URL `Vite::asset()` ile host manifestinden çözülür ama etiketi `AssetManager` klasik olarak yazar (`Vite.php:900-911` URL döndürür; hot modda dev sunucu adresi). İkincisi sırayı korur ve sunum tek elde kalır.

| Konu | Etki |
|---|---|
| Host kazancı | Panel CSS'i host'un kendi derlemesinden: yayınlanan view'lardaki host sınıfları derlenir, host `npm run dev` çalıştırırken panel stilinde HMR, tek manifest, Laravel'in preload/integrity mekanizması (`Vite.php:398-472`) |
| BC | Opt-in: varsayılan davranış ve sözleşmeler değişmez. Maliyet, ikinci bir varlık yolunun bakımı, belgelenmesi ve test edilmesidir |
| Kurulum adımları | Host girişi ekler, config'i açar, `npm run build` / `npm run dev` çalıştırır. Mod açıkken o host'ta panel Node'suz çalışmaz; söz yalnız varsayılan modda yaşar |
| Çift yükleme riski | Config yanlış ayarlanırsa sayfa iki tam Tailwind + daisyUI stil dosyası ve iki `window.Tardis` kaydı taşır. Betik IIFE'si tekrar çalışmaya karşı korumasızdır: `resources/js/app.js:354-358`'deki `tardis-toast` dinleyicisi ikinci kez eklenir, her bildirim iki kez görünür. Sert bir guard + test şart |
| Tailwind taraması | Giriş paket CSS'i olduğundan kendi `@source` satırları yine paket dizinini tarar. Yayınlanmış view'lar `resources/views/vendor/tardis`'e gider; onları host'un kendi CSS'inde ayrıca taraması gerekir. Derlemeyi host'un kurduğu `tailwindcss`/`daisyui` sürümleri yapar (composer kurulumunda paketin `node_modules`'u yoktur) — sürüm kayması panel görünümünü bozabilir |
| daisyUI tema üretimi | Temalar zaten build dışıdır (`themes: false` + runtime `[data-theme]`); B bu yönüyle kolaydır. Host kendi daisyUI derlemesini panel sayfasına koyarsa runtime tema kurallarıyla çakışır — belgelemek gerekir |
| CI | `build-assets` işi etkilenmez (ci.yml:120-142). Yeni moda test (config matrisi, manifest fixture'ı) ve doctor denetimi gerekir |

### C — Yalnızca belgeleme

Kod değişikliği yok. R56'nın "Plugin/host için Tailwind" satırı zaten söz veriyor: "Kendi derlemesini yapan host için `@source "vendor/yellow-three/tardis/resources/views"` satırı belgelenir" (`docs/backlog.md`, R56 kararları, *Plugin/host için Tailwind* satırı) — belge hâlâ yazılmadı. C, bu satırı ve etrafındaki rehberi `docs/CUSTOMIZATION.md`'ye koymaktır: rehber, host'un kendi CSS'ini `source(none)` + dar `@source` ile derlemesini, çıktıyı `tardis.assets.css` ile panel sayfalarına bağlamasını, daisyUI bileşen sınıflarının çekirdek CSS'ten geldiğini ve kendi `@plugin "daisyui"` derlemesini panel sayfasına koymamasını anlatır.

Maliyet: host kendi derlemesini getirdiği için sayfada iki Tailwind derlemesi bir arada olabilir (bayt ve örtüşme riski; dar `@source` ile küçülür). HMR yalnızca host'un kendi dev akışında varsa vardır. Paketin test yüzeyi değişmez.

## 3. R56 ile karşılaştırma

R56'ın kararı (`docs/backlog.md`, R56 kararları, *Vite: tek davranış* satırı): iki ayrı config kalır (IIFE gerekçesi geçerli), geliştirmede çekirdek betik klasik yüklenir, CSS için `@vite/client` eklenir, hot dosyasına gerçek sunucu adresi yazılır. Kod bugün tam bunu yapar (commit `180dbe8`).

**B, kararın harfine aykırı değildir**: paketin iki config'i ve IIFE'si dokunulmadan kalır; hatta IIFE kararı B'nin sınırıdır (JS modül girişi olamaz). Kararın ruhuna göreyse bir gerilim vardır: R31'den beri konumlandırma "host Node build'i gerekmez" (`docs/backlog.md`, tasarım kararları, *Tailwind* satırı) ve R56 yayınlama akışını kaldırıp tek sunum yolu getirdi. B varsayılanı bozmaz, ama hash'li rotanın yanına ikinci bir sunum yolu açar. C ise çelişki değil, R56'nın `@source` sözünün (`docs/backlog.md`, R56 kararları, *Plugin/host için Tailwind* satırı) gecikmiş yerine getirilmesidir.

## 4. Öneri

**C'yi şimdi yap, B'yi uygulama; R63 bu notla kapatılsın.** Kazanç dar bir kitleye dokunur — paneli tema ve özel CSS düzeyinin ötesinde, Tailwind sınıflarıyla yeniden stillendirmek isteyen hosta — ve mevcut üç katman (tema verisi, `custom_css`, `tardis.assets.css`) yaygın uyarlamayı zaten karşılar. B'nin maliyeti yapısal (ikinci sunum yolu, çift yükleme guard'ı, sürüm kayması, yeni test matrisi) ve opt-in olduğu için ertelenmesi hiçbir şeyi pahalılaştırmaz: istendiği gün eklenebilir.

C seçilirse dokunulacak yer: `docs/CUSTOMIZATION.md`'ye bir bölüm (yukarıdaki içerik). B ileride seçilirse dokunulacak yerler: `AssetManager::coreAssets()` / `styles()` (mod anahtarı, `Vite::__invoke` çıktısı, JS için `Vite::asset()` + klasik etiket), `config/tardis.php` (`assets.mode`), `tardis:doctor` denetimi, `tests/Unit/AssetManagerTest.php` + yeni entegrasyon testi, README ve CUSTOMIZATION.

## 5. Açık sorular

1. Paneli Tailwind düzeyinde yeniden stillendiren gerçek bir host var mı? B'nin tek güçlü gerekçesi bu olurdu; geri bildirim yokken maliyeti karşılamaz.
2. B yapılırsa JS nerede kalsın: hash rotasında mı (öneri: hayır, iki sistem), `Vite::asset()` + klasik etikette mi (öneri: bu)?
3. R56 planı statik sunum için `tardis.assets.publish = true` seçeneği söylüyordu (`docs/backlog.md`, R56 kararları, *Çekirdek varlıklar da hash'li rotadan* satırı); koda girmedi, config'te yok. Bilerek mi düştü, yoksa unutuldu mu? Karar notu istenir.
4. README'de bu notla ilgisi olan üç bayat iddia var: "publish the compiled assets" (README.md:29 — kurulum yayınlama yapmıyor, `src/Commands/InstallCommand.php:35-46`; komutun docblock'u ve soru metni de "publish assets" diyor), "Themes are discovered from a Vite manifest" (README.md:61 — manifest kullanılmıyor, `docs/constraints.md:104`) ve gereksinim listesindeki "Vite + Tailwind/DaisyUI" (README.md:18 — host için gerekli değil). R65 (doküman hijyeni) bunlara dokunmadı; ayrı bir küçük doküman işi olarak açılsın mı?
5. `laravel/vite-plugin` npm paketinin host tarafındaki davranışları (giriş yapılandırması, hot dosyası yazımı) bu depodan doğrulanamadı. B seçilirse gerçek bir host uygulamasında doğrulanmalı.
