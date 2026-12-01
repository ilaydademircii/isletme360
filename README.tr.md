# İşletme360

**[English](README.md)** · Türkçe

**Yemek fabrikaları, yurtlar, lokantalar ve küçük işletmeler için çok işletmeli (multi-tenant) yönetim yazılımı.**

Menü ve reçeteden stoğa, alımdan faturaya, personelden cari hesaba kadar bir işletmenin günlük işini tek yerde toplar. Canlı ortamda gerçek işletmelerle çalışacak şekilde kurulmuştur.

> **Not:** Bu depo projenin vitrinidir: özellikler, mimari kararlar ve seçilmiş kod örnekleri burada. Kaynak kodun tamamı ticari nedenlerle gizli bir depoda tutulur. Görüşmede ekran paylaşarak kodu birlikte gezebiliriz.

**İçindekiler:** [Genel bakış](#genel-bakış) · [Öne çıkan özellikler](#öne-çıkan-özellikler) · [Mimari kararlar](#mimari-kararlar) · [Kod örnekleri](#kod-örnekleri) · [Teknoloji](#teknoloji) · [Test ve kalite](#test-ve-kalite)

---

## Genel bakış

Bir işletmenin **türü** (fabrika, yurt, yemekhane, lokanta, üretim, market, hizmet) başlangıç düzenini belirler. Hangi bölümlerin açık olacağı işletme bazında anahtarlarla ayarlanır. Aynı program bu yüzden hem yemek fabrikasına hem lokantaya hem de küçük bir pastaneye uyar.

| Alan | Neler var |
|---|---|
| **Menü ve reçete** | Öğünler, aylık menü, menü önerisi, reçeteler, kişi başı maliyet |
| **Stok ve alım** | Malzemeler, tedarikçiler, sayım, alımlar, alım planı |
| **Üretim** | Öğüne bağlı üretim kaydı, parti üretimi, hazır ürün stoğu |
| **Satış (adisyon)** | Masa, sipariş, hesap, açık hesap müşterileri, bakiye mesajı, vadesi gelenler |
| **Finans** | Cari hesaplar, kasa/banka, çek-senet, giderler, gelen/giden fatura, kâr-zarar |
| **İnsan kaynağı** | Personel, puantaj, bordro |
| **Yapay zekâ** | Sohbetle sorgulama, dosyadan taslak çıkarma, onay kartı |
| **Platform** | Hesap açma başvurusu, paketler, abonelik, yedekleme, kurulum rehberi |

---

## Öne çıkan özellikler

_Görseller örnek (demo) veriyle alınmıştır._

### Menü önerme

İşletmenin geçmiş menülerinden öğrenip boş günler için alternatif menüler hazırlar.

- Hangi yemek çeşitlerinin bir arada geldiğini ve hangi yemeklerin birlikte yapıldığını geçmişten öğrenir.
- Her öğün için kişi başı maliyeti gösterir.
- Aynı yemeğin çok yakın günlerde tekrar gelmesini engeller.
- Neye göre kurulduğunu açıkça yazar.
- Öneri kendiliğinden menüye yazılmaz; kullanıcı onaylayınca uygulanır.
- Planlama, ayrı ve durumsuz çalışan küçük bir Python servisinde yapılır.

<img src="ekran-goruntuleri/menu-onerme.png" alt="Menü önerme" width="640">

### e-Fatura okuma

Tedarikçiden gelen fatura dosyasını okuyup alıma çevirir.

- XML ya da ZIP yüklenir; satıcı, kalemler, iskonto ve KDV okunur.
- Fatura işletmeye kesilmiş mi diye kontrol edilir.
- Aynı fatura ikinci kez kaydedilmez.
- Okunan kalemler tek tuşla alıma aktarılır.
- Okuma kural tabanlıdır ve ücretsizdir (yapay zekâ kullanmaz); ayrı bir Python servisi olarak çalışır.

<img src="ekran-goruntuleri/efatura-yukleme.png" alt="e-Fatura yükleme" width="640">

Okunan faturanın kalemleri, iskontosu ve KDV'si:

<img src="ekran-goruntuleri/efatura-okuma.png" alt="e-Fatura okuma" width="640">

### Yapay zekâ asistanı

Sohbetle işletme rakamlarını sorgular ve kayıt taslağı hazırlar.

- "3100 TL'lik gıda alımı yaz" gibi bir istekten **onay kartı** üretir.
- Kartta KDV dahil/hariç hesabı, kategori ve tarih görünür.
- Kayıt yalnızca kullanıcı "Onayla ve kaydet"e basınca, yetkisi denetlenen normal API üzerinden yazılır.
- Kart "Kaydedildi" olarak işaretlenir.

_Ekran görüntüsünde gerçek ad ve firma bilgileri kapatılmıştır._

<img src="ekran-goruntuleri/asistan.png" alt="Yapay zekâ asistanı onay kartı" width="640">

### Stok durumu

Depodaki güncel durumu maliyetiyle birlikte gösterir.

- Güncel miktar, asgari stok uyarısı, parti maliyeti ve ortalama maliyet.
- Bir malzemeye tıklayınca partileri ve hareket geçmişi açılır.

<img src="ekran-goruntuleri/stok.png" alt="Stok durumu" width="640">

---

## Mimari kararlar

### 1. İşletmeler birbirinin verisini göremez

Çok işletmeli sistemlerin en büyük riski, bir sorguda `where tenant_id = ?` koşulunu unutmaktır. İzolasyonu tek katmana bırakmadım:

| Katman | Ne yapar |
|---|---|
| **Uygulama** | Her model `BelongsToTenant` özelliğini kullanır; sorgular işletmeye göre otomatik süzülür, işletme bilinmiyorsa **boş** döner. |
| **Veritabanı** | PostgreSQL **satır güvenliği (RLS)**: satır yalnızca oturumun `app.tenant_id` değeriyle eşleşiyorsa görünür. `FORCE` ile uygulama rolüne de uygulanır. |

- İşletmeler arası bakması gereken istisnalar (ör. girişte e-posta arama) `TenantContext::asSystem()` ile **açıkça** işaretlenir.
- Kurallar testlerle zorlanır: RLS'siz yeni tenant tablosu ya da `auth`/`tenant` ara katmanı olmayan rota testi kırar.
- İlgili kodlar: aşağıdaki [Kod örnekleri](#kod-örnekleri) bölümü

### 2. Para hesaplarında kayan noktalı sayı yok

Tutarlar, KDV ve bakiyeler `float` ile değil, sabit hassasiyetli ondalık/dizgi tabanlı hesaplanır; kuruş farkı oluşmaz.

### 3. Denetim kaydı değiştirilemez

`audit_logs` kayıtları silinemez ve güncellenemez. Bunu uygulama değil **veritabanı tetikleyicisi** zorlar.

### 4. Yetki: rol, izin ve bölüm anahtarı

- Kullanıcı bir **rol**e, rol de **izin**lere sahiptir (`kullanici.yonet`, `adisyon.gecmis` gibi).
- Üstüne işletme bazlı **bölüm anahtarları** gelir. Kapalı bölümün hem menüsü gizlenir hem API'si kapanır.
- Bağımlılıklar otomatik çözülür (menü ⇒ tarifler ⇒ stok).

### 5. Yapay zekâ kendi başına kayıt yazmaz

- Asistan taslak hazırlar, **kullanıcı onaylar**, kayıt normal yetki kontrolünden geçer.
- Kartın durumu (bekliyor, kaydedildi, vazgeçildi) sohbet geçmişine de işlenir; asistan "kaydedildi mi?" sorusuna tahmin yürütmez.

### 6. Güvenlik

- İki aşamalı doğrulama (2FA) ve şifremi unuttum akışı
- İşletme sıfırlama için onay adımı
- İşletmenin kendi SMS/WhatsApp şifre ve anahtarları şifreli saklanır
- Her işletmenin verisi yalnızca kendisine aittir (KVKK)

---

## Kod örnekleri

Mimari kararların çekirdeğini gösteren, olduğu gibi alınmış dosyalar (`ornek-kod/` klasörü). Hepsi küçük ve tek başına okunabilir.

| Dosya | Ne gösterir |
|---|---|
| [`BelongsToTenant.php`](ornek-kod/BelongsToTenant.php) | Modeli işletmeye bağlayan özellik: sorgu süzme, kayda işletme yazma, başka işletmeye taşımayı engelleme |
| [`TenantScope.php`](ornek-kod/TenantScope.php) | Her sorguyu işletmeye göre süzer; işletme yoksa **boş döner** (güvenli kapanır) |
| [`TenantContext.php`](ornek-kod/TenantContext.php) | Geçerli işletmeyi tutar, veritabanı oturumuna da yazar; işletmeler arası istisnalar `asSystem()` ile açıkça işaretlenir |
| [`TenantRowSecurity.php`](ornek-kod/TenantRowSecurity.php) | Tabloya PostgreSQL satır güvenliği (RLS) politikası ekler |
| [`TenancyGuardsTest.php`](ornek-kod/TenancyGuardsTest.php) | Yeni bir tablo RLS'siz eklenirse testin kırılması: izolasyon, birinin hatırlamasına bağlı değil |
| [`balanceMessage.ts`](ornek-kod/balanceMessage.ts) ve [testi](ornek-kod/balanceMessage.test.ts) | Müşteriye gidecek bakiye mesajı ve WhatsApp/SMS bağlantıları: küçük, saf, testli ön uç kodu |

---

## Teknoloji

| | |
|---|---|
| **Arka uç** | Laravel 13 (PHP 8.3), REST API (`/api/v1`), Sanctum, PostgreSQL 17 |
| **Ön uç** | React, TypeScript, Vite, Tailwind CSS, TanStack Query; mobil için Capacitor planlandı |
| **Yardımcı servisler** | e-Fatura okuyucu ve menü planlayıcı: ayrı, durumsuz küçük Python servisleri |
| **Kalite araçları** | Pint, Larastan, ESLint, PHPUnit, Vitest, GitHub Actions |
| **Sunucu** | Ubuntu, nginx, tek komutla güncelleme betiği, otomatik yedekleme ve geri yükleme denemesi |

---

## Test ve kalite

- Arka uçta 140'tan fazla test sınıfı, ön uçta 160'tan fazla Vitest dosyası
- Mimari kurallar da test edilir: tenant izolasyonu, RLS varlığı, rota ara katmanları
- Her push'ta GitHub Actions: Pint, Larastan, PHPUnit (gerçek PostgreSQL 17 ile), ESLint, derleme ve ön uç testleri

## Geliştirme süreci

Tek geliştirici, gerçek bir işletmenin ihtiyaçlarıyla adım adım büyüttü; 570'ten fazla commit. Plan, karar kayıtları ve raporlar (iş türleri, cari hesap, fatura, performans ölçümü, satış ve abonelik planı) kodun yanında `docs/` klasöründe tutulur.

## İletişim

**Zehra İlayda Demirci** · [zilaydademirci@gmail.com](mailto:zilaydademirci@gmail.com) · [LinkedIn](https://www.linkedin.com/in/zehrailaydademirci)
