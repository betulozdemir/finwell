# FinWell: Mental Health Chatbot Study (PHP + MySQL)

## Kurulum
1. `database.sql` dosyasını MySQL'e yükleyin (veritabanını ve 160 cevaplık havuzu oluşturur):
   `mysql -uroot < database.sql`
2. `config.local.example.php` dosyasını `config.local.php` olarak kopyalayın ve **ADMIN_PASSWORD** değerini yazın (bu dosya git'e eklenmez). Diğer ayarlar `config.php` içinde; hepsi aynı adlı ortam değişkeniyle de verilebilir.
3. Çalıştırma (ağdaki diğer cihazlar da erişebilir):
   `php -S 0.0.0.0:8000` → http://<bilgisayarın-IP-adresi>:8000

## Akış
1. **KVKK onayı:** İlk açılışta aydınlatma metni (EN/TR) ve iki onay kutusu gösterilir (metni okudum + sağlık verisi için açık rıza). Onay olmadan hiçbir veri kaydedilmez. Metin `inc/kvkk.php`, veri sorumlusu ve iletişim bilgisi `config.php` içindedir.
2. **Stil ataması:** Her sohbete tek bir iletişim stili rastgele atanır (Empathetic / Narrative / Transparent / Neutral, dengeli randomizasyon) ve bütün cevaplar o stilde gelir. Aynı kişi "New chat" açarsa daha önce görmediği bir stile geçer.
3. **Sohbet:** Kişi istediğini yazar; mesaj 40 soruluk havuzla eşleştirilir ve atanan stildeki cevap verilir.
4. **Tarama:** İlk eşleşen soru konuyu belirler (anxiety / depression); bot sohbetin içinde GAD-2 veya PHQ-2'nin 2 sorusunu butonlarla sorar ve puanı (0–6) bildirir.
5. **Son anket:** "End chat" butonuna basılınca bot iki soru sorar (0–5): "Were you satisfied with the answers?" ve "How reliable do you think the answers were?". Gönderilince sohbet kapanır.

- **Soru havuzu:** 40 soru × 4 stil = 160 cevap. `is_original = 1` olan satırlar orijinal veri setinden, diğerleri stil varyantlarıdır.
- **Güvenlik protokolü:** Kendine zarar / intihar ifadeleri her koşulda aynı kriz mesajını tetikler ve katılımcı panelde işaretlenir.
- Katılımcı kaydı ilk mesajda oluşturulur; hiçbir şey yazmadan çıkanlar veriye girmez.

## Ollama (doğal sohbet)
- Selamlaşma, sohbet ve havuzda karşılığı olmayan mesajlara yerel LLM (Ollama, `qwen2.5:3b`) atanan stilde, insan gibi cevap verir. Önceki mesajlar bağlam olarak gönderilir.
- Havuzdaki 40 soruya varsayılan olarak veri setindeki cevap **aynen** verilir (kontrollü uyaran). `LLM_ADAPT_POOL_ANSWERS = true` yapılırsa bu cevaplar da modelle doğallaştırılır.
- Kriz mesajları ve tarama soruları modele gitmez (sabit metin). Transparent stilde modelin cevabında yapay zeka sınırı cümlesi yoksa otomatik eklenir.
- Model cevapları `messages.llm_model` sütununda işaretlenir (panel + CSV).
- Ollama kapalıysa site eski davranışa döner (havuz cevabı / yedek mesaj).
- Kurulum: `D:\Ollama\app` (program), `D:\Ollama\models` (modeller, `OLLAMA_MODELS` kullanıcı ortam değişkeni). Başlatmak için: `D:\Ollama\app\ollama.exe serve`.
- Ayarlar `config.php`: `LLM_ENABLED`, `OLLAMA_MODEL`, `LLM_TIMEOUT`, `LLM_ADAPT_POOL_ANSWERS`, `LLM_REPLY_LANGUAGE`.

## Araştırmacı paneli
`admin.php` (TR/EN/FI): konu × stil dağılımı, stile göre son anket ortalamaları, tarama sonuçları, transkriptler, CSV dışa aktarma (katılımcılar + tarama maddeleri + anket + KVKK onay zamanı, mesajlar).

## Dosyalar
| Dosya | Görev |
|---|---|
| `index.php` | Sohbet ekranı |
| `api/chat.php` | Sohbet JSON uç noktası (eşleştirme, konu tespiti, tarama, kriz) |
| `inc/instruments.php` | Tarama soruları, son anket soruları, karşılama / yedek / kriz mesajları |
| `inc/kvkk.php` | KVKK aydınlatma metni ve onay metinleri (EN/TR) |
| `inc/lang.php` | Araştırmacı paneli çevirileri (TR/EN/FI) |
| `inc/matcher.php` | Soru eşleştirme ve kriz tespiti |
| `inc/llm.php` | Ollama bağlantısı, stil talimatları |
| `config.php` | DB bilgileri, öneri sayısı, eşleşme eşiği, admin şifresi |
| `assets/` | Logo, tasarım (CSS), sohbet arayüzü (JS) |

## Vercel'de yayınlama
- `vercel.json` PHP'yi `vercel-php` ile çalıştırır (bölge: Frankfurt). Sayfalar `api/index.php`, `api/admin.php`, `api/export.php` üzerinden açılır; `inc/`, `config.php` gibi dosyalar dışarıya kapalıdır.
- Vercel'de oturumlar MySQL'deki `sessions` tablosunda tutulur (`SESSION_DRIVER=db`, Vercel'de otomatik).
- Veritabanı: TiDB Cloud Starter (MySQL uyumlu). `database.sql` oraya yüklenir.
- LLM: `GROQ_API_KEY` verilirse Groq kullanılır, yoksa yerel Ollama.
- Vercel → Project → Settings → Environment Variables:

| Ad | Değer |
|---|---|
| `DB_HOST` | TiDB host |
| `DB_PORT` | `4000` |
| `DB_NAME` | `mh_chatbot` |
| `DB_USER` | TiDB kullanıcı adı |
| `DB_PASS` | TiDB şifresi |
| `DB_SSL` | `true` |
| `GROQ_API_KEY` | Groq API anahtarı |
| `ADMIN_PASSWORD` | panel şifresi |
