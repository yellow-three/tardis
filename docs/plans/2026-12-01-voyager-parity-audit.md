Durum: kabul bekliyor — R68 (Voyager eşitlik denetimi)

# Voyager 1.x / 2.x ↔ Tardis eşitlik denetimi (2026-12-01)

## Neden

Voyager eşitlik listesini tutan iki plan (`voyager-transfer.md` → R9, `voyager-ii-features.md` → R12) gitignore'lu `.omo/plans/` altındaydı ve kayboldu. Backlog kalan işlerin R36–R44'e taşındığını söylüyordu, ama listenin tamamı doğrulanamıyordu. Bu denetim listeyi kaynak koddan yeniden kurar.

## Yöntem

- Kaynaklar: Voyager 1.7 ve 2.x kaynak kopyaları (`research/voyager-1.7`, `research/voyager-2.x`; git'te değil, `.gitignore`), resmi belgeler (`research/voyager-1x-docs`, `research/voyager-2x-docs`) ve Tardis `master` + `docs/plan-1.1`.
- İki bağımsız ilk tarama yapıldı: omo (`custom-freellmapi/auto`, 155 satır) ve opencode (`opencode/beam-free`, 233 satır; `big-pickle` ve `deepseek-v4.1-flash-free` ücretsiz sınıra takıldı). İki tarama, "eksik" listelerinde neredeyse hiç örtüşmedi.
- **Düzeltme (2026-12-02):** ilk sürüm "her iddia tek tek kontrol edildi" diyordu; bu doğru değildi. Öne çıkan eksikler koddan kontrol edildi, opencode belgesinin "kısmi/yok" satırları ise sonradan okundu. "Var" denen satırlar tek tek kontrol edilmedi. Ham taramalar commit'lenmedi, çünkü ikisi de yanlış iddialar içeriyor.

## Özet

Voyager'ın kullanıcıya görünen yüzeyinin büyük kısmı Tardis'te var. Alan tiplerinde Tardis iki sürümün birleşiminden geniştir: V1'in 24 handler'ından yalnızca `multiple_checkbox` ve `multiple_images` için karşılık yok. BREAD, medya, menü, ayarlar, roller, dashboard, plugin sözleşmeleri, komutlar ve ön yüz yardımcıları (`setting()`, `menu()`) eşleşiyor. Tardis'in Voyager'da olmayan üstünlükleri: 2FA, oturum listesi, kılığa girme, denetim kaydı, JSON API, XLSX, komut paleti, bildirimler, migration üreten Database ekranı, SVG temizleme, medya kullanım takibi.

Doğrulanmış eksikler dar bir kümeye iniyor: Voyager içe aktarıcısının atladığı alan tipleri, V2'nin alan düzeyindeki birkaç özelliği (dizi doğrulama, liste kırpma, iki bayrak) ve V1'in birkaç kolaylığı (seçeneği modelden alma, medya kırpma, resim yardımcısı, harita).

## Doğrulanmış eksikler (backlog'da yoktu)

| ID | Eksik | Voyager kanıtı | Tardis bugün | Öncelik | Boyut |
|---|---|---|---|---|---|
| R69 | **Voyager içe aktarıcısının atladığı tipler.** `multiple_checkbox` → `select_multiple`, `multiple_images` → çoklu `media_picker` eşlenmeli; ayar aktarımında `rich_text_box` düz `textarea`'ya düşüyor, `markdown_editor` hiç eşlenmiyor | `voyager-1.7/src/FormFields/MultipleCheckboxHandler.php`, `MultipleImagesHandler.php`; ayar tipleri `voyager-1.7/resources/views/settings/index.blade.php` | `src/Import/Voyager/FieldMapper.php` `TYPES` listesinde yoklar → "has no Tardis equivalent" diye atlanıyor; `VoyagerImporter.php` ayar tipi eşlemesi | P1 | S |
| R70 | **Dizi elemanı doğrulama:** `repeater`, `simple_array` ve `has_many` satırlarına satır başına kural (`field.*.alt:kural`) | `voyager-2x-docs/bread/validation.md` → *Validating array elements* | `src/Bread/FieldValidationRules.php` yalnızca alanın kendisine kural kuruyor; `RepeaterField`/`HasManyField` içinde kural yok | P1 | M |
| R71 | **Listede alan başına kırpma:** metin alanlarında `strip_tags` + `display_length` | `voyager-2.x/src/Formfields/Text.php` `browse()` → `Str::limit(strip_tags(...), display_length ?? 150)` | `Formfield::browse()` değeri olduğu gibi döndürüyor (`src/Formfields/Formfield.php:174`); hiçbir tip ezmiyor | P2 | S |
| R72 | **Alan bayrakları `notTranslatable` / `notAsSetting`:** builder bir tipi "çevrilebilir" ya da "ayar olarak" sunmasın | `voyager-2.x/src/Classes/Formfield.php:11-12`, `voyager-2.x/src/Manager/Breads.php:325-326` | `src/Formfields` içinde karşılığı yok | P2 | S |
| R73 | **Seçenekleri modelden alma:** `select` / `select_multiple` seçeneklerini model metodundan (`{alan}List()`) okumak | `voyager-1.7/resources/views/formfields/select_dropdown.blade.php:27`, `select_multiple.blade.php:14` | `SelectField` yalnızca sabit `options` dizisi (`src/Formfields/Types/SelectField.php:11-21`) | P2 | S |
| R74 | **Ön yüz resim yardımcısı:** depolanmış yolu URL'ye ve adlı küçük resme çeviren `image()` / `thumbnail()` | `voyager-1.7/src/Voyager.php:261` (`image()`) | Ön yüz yardımcıları yalnızca `setting()` ve `menu()` (`src/helpers.php`, `src/helpers-global.php`); `ImageField` adlı küçük resimleri üretiyor ama ön yüzden okuma yardımcısı yok | P2 | S |
| R75 | **Medya ekranında etkileşimli kırpma** | `voyager-1.7/resources/views/media/manager.blade.php` (cropper) | `src/Media/ImageProcessor.php` yalnızca tanımlı küçük resimleri kırpıyor; medya ekranında kırpma aracı yok | P2 | M |
| R76 | **`DynamicInput` ya bağlansın ya kaldırılsın (2.0)** | `voyager-2.x` plugin tercih formu | `src/Formfields/DynamicInput.php` var ama hiçbir yerde kullanılmıyor (yalnızca `LegacyNames` eski adı) | P2 | S |
| R77 | **Koordinat alanında harita seçici** (isteğe bağlı, varsayılanı dış servissiz: Leaflet/OSM gibi; Google anahtarı config ile) | `voyager-1.7/resources/views/formfields/coordinates.blade.php:19` (Google Maps) | `resources/views/formfields/coordinates.blade.php`: iki sayı kutusu (lat/lng) | P2 | M |

**Henüz R numarası verilmemiş, karar bekleyen iki eksik** (ilk sürümde yanlışlıkla "iddia yanlış" denmişti):

- **Ayarları dile göre yazma:** V2 `Settings::set($key, $value, $locale)`. Tardis'te `Setting::$translatable` okunuyor ve ekranda rozet var, ama `SettingsManager::set()` dil parametresi almıyor.
- **Plugin güncelleme denetimi:** V2 `resources/assets/components/Plugins.vue` (`checkUpdates`). Tardis'te yok.

R70 notu (2026-12-03): yukarıdaki satır eksik. Düz listeler (`simple_array` gibi) için `element_validation` zaten vardı; R70 yalnızca `repeater` ve `has_many` satırlarını kapsar.

R74 notu: `docs/MIGRATING_FROM_VOYAGER.md` bugünkü yolu (`Storage::url` + `ImageField::thumbnailPath()`) anlatıyor; eksik olan yalnızca kısa yardımcı.

## Bilerek alınmayanlar ve sonraya kalanlar

| Konu | Karar | Gerekçe |
|---|---|---|
| `translations` tablosu | Bilerek yok | Çeviriler JSON kolonda (backlog *Kapsam dışı*); içe aktarıcı dönüştürür |
| Vue/Inertia arayüzü (V2) | Bilerek yok | Livewire + Alpine kararı (backlog *Kapsam dışı*) |
| Doctrine DBAL (V1) | Bilerek yok | Şema keşfi Laravel şema builder ile |
| Tam Compass | Bilerek kısıtlı | Salt okunur log + izin listeli komut çalıştırıcı (R29 kararı) |
| `users.role_id` tek rol kolonu (V1) | Bilerek yok | `tardis_role_user` pivotu, çoklu rol |
| Panel dilleri (V1: 34, Tardis: 6) | Sonra | Topluluk çevirisiyle; altyapı hazır (`lang/`, RTL) |
| Polymorphic ilişki alanları | Eşitlik konusu değil | V1 ve V2'de de alan olarak yok; `ModelReflector` `morphTo`/`morphMany`'yi tanıyor |
| Kullanıcının liste sütunlarını seçmesi | Eşitlik konusu değil | Voyager'da yok; kayıtlı görünümler (R55) var |
| Alan düzeyinde `delete` bayrağı (V1 `data_rows`) | Gerekmez | V1'de yalnızca silme onayında görünürlük; işlevsel karşılığı yok |
| `Voyager::onLoadingView()` | Gerekmez | `tardis.page` olayı ve view yayını aynı ihtiyacı karşılıyor |

## Taramalarda çıkan ve yanlış olduğu doğrulanan iddialar

Ajanların "yok/kısmi" dediği ama kodda olan maddeler, tekrar sorulmasın diye:

| İddia | Gerçek |
|---|---|
| BREAD yetkisi üretiliyor ama kontrol edilmiyor | Bütün BREAD sayfaları (`resources/views/livewire/pages/bread/{index,create,edit,read,order,manage}`) ve API (`src/Http/Middleware/ApiAccess.php`) kontrol ediyor |
| Lifecycle'da `browse`/`read`/`edit`/`update($old)` yok | `src/Formfields/Formfield.php:174-247` |
| "Tüm diller / aktif dil" doğrulama modu yok | `validation_mode` (`src/Bread/FieldValidationRules.php:171`, `config/tardis.php`) |
| Plugin ayar ekranı yok | `Provider\SettingsComponent`, Plugins ekranı (`plugins.blade.php:70`) |
| Plugin sürümü `InstalledVersions` ile okunmuyor | `src/TardisManager.php:139-140` |
| Database ekranı migration yazmıyor | `src/Database/MigrationWriter.php`, `tardis.database.migrations.mode` (R52) |
| Builder'da scope seçimi yok | `bread-builder.php:129` (`$scope`) |
| `FilterLayouts` var | Yok; R59'da açık |
| Voyager'da CSV dışa/içe aktarma vardı | İki sürümde de yok (Tardis'e R46 ile geldi) |
| `multiple_images` yalnızca "kısmi" | İçe aktarıcı bu tipi atlıyor → R69 |
