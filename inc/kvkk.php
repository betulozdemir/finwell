<?php
/**
 * KVKK privacy notice (aydınlatma metni) and consent texts shown before the chat.
 * Controller and contact come from config.php. Change KVKK_VERSION there when you edit this text.
 * NOTE: have the final text checked by your institution / ethics committee.
 */
function kvkk_texts(): array {
    $c = e(KVKK_CONTROLLER);
    $m = e(KVKK_CONTACT);
    return [
        'en' => [
            'tab'     => 'English',
            'title'   => 'Privacy notice and consent',
            'lead'    => 'Before you start chatting with ' . APP_NAME . ', please read how your data will be used in this research study (Turkish Personal Data Protection Law No. 6698, "KVKK").',
            'body'    => <<<HTML
<h4>1. Data controller</h4>
<p>$c, contact: $m.</p>
<h4>2. What we collect</h4>
<ul>
  <li>The messages you write in the chat and the chatbot's replies</li>
  <li>Your answers to two short screening questions (GAD-2 or PHQ-2)</li>
  <li>Your ratings of the chatbot's answers</li>
  <li>A random participant code and the time of each message</li>
</ul>
<p>We do <strong>not</strong> ask for your name, e-mail address or phone number. Please do not write identifying information in the chat. Because the conversation is about your mental wellbeing, it may contain <strong>health-related data</strong>, a special category of personal data under KVKK Article 6.</p>
<h4>3. Purpose and legal basis</h4>
<p>Your data is processed only for this scientific study on how chatbot communication styles are perceived, on the basis of your <strong>explicit consent</strong> (KVKK Articles 5 and 6).</p>
<h4>4. Sharing and storage</h4>
<p>Your data is not sold or shared with third parties. It is stored securely and accessed only by the research team. Results are published only in aggregate, anonymised form. Data is kept for as long as the study requires and is then deleted or anonymised.</p>
<h4>5. Your rights (KVKK Article 11)</h4>
<p>You can ask whether your data is processed, request information, correction or deletion, and withdraw your consent at any time by contacting $m and quoting your participant code. Taking part is voluntary; you can stop at any time.</p>
HTML,
            'check1'  => 'I have read and understood the privacy notice.',
            'check2'  => 'I give my explicit consent to the processing of my data, including health-related data, for this research study.',
            'accept'  => 'Accept and start chatting',
            'decline' => 'I do not accept',
            'declined_title' => 'You have not given consent',
            'declined_body'  => APP_NAME . ' can only be used with your consent. No data has been stored. You can close this page, or go back if you change your mind.',
            'back'    => 'Go back',
        ],
        'tr' => [
            'tab'     => 'Türkçe',
            'title'   => 'Aydınlatma metni ve açık rıza',
            'lead'    => APP_NAME . ' ile sohbete başlamadan önce, bu araştırmada verilerinizin nasıl kullanılacağını lütfen okuyun (6698 sayılı Kişisel Verilerin Korunması Kanunu, "KVKK").',
            'body'    => <<<HTML
<h4>1. Veri sorumlusu</h4>
<p>$c, iletişim: $m.</p>
<h4>2. İşlenen veriler</h4>
<ul>
  <li>Sohbette yazdığınız mesajlar ve sohbet robotunun cevapları</li>
  <li>İki kısa tarama sorusuna (GAD-2 veya PHQ-2) verdiğiniz cevaplar</li>
  <li>Cevaplara verdiğiniz puanlar</li>
  <li>Rastgele bir katılımcı kodu ve mesajların zamanı</li>
</ul>
<p>Adınız, e-posta adresiniz veya telefon numaranız <strong>istenmez</strong>. Lütfen sohbette kimliğinizi belirleyecek bilgi paylaşmayın. Sohbet ruh sağlığınızla ilgili olduğundan, KVKK'nın 6. maddesi kapsamında özel nitelikli kişisel veri olan <strong>sağlık verisi</strong> içerebilir.</p>
<h4>3. İşleme amacı ve hukuki sebep</h4>
<p>Verileriniz yalnızca sohbet robotu iletişim stillerinin nasıl algılandığını inceleyen bu bilimsel araştırma amacıyla, <strong>açık rızanıza</strong> dayanılarak işlenir (KVKK madde 5 ve 6).</p>
<h4>4. Aktarım ve saklama</h4>
<p>Verileriniz satılmaz ve üçüncü kişilerle paylaşılmaz. Güvenli biçimde saklanır ve yalnızca araştırma ekibi tarafından erişilir. Sonuçlar yalnızca toplu ve anonim olarak yayımlanır. Veriler araştırmanın gerektirdiği süre boyunca saklanır, ardından silinir veya anonim hale getirilir.</p>
<h4>5. Haklarınız (KVKK madde 11)</h4>
<p>Verilerinizin işlenip işlenmediğini öğrenme, bilgi talep etme, düzeltilmesini veya silinmesini isteme ve rızanızı dilediğiniz zaman geri alma haklarına sahipsiniz. Bunun için katılımcı kodunuzla birlikte $m adresine başvurabilirsiniz. Katılım gönüllüdür; istediğiniz zaman bırakabilirsiniz.</p>
HTML,
            'check1'  => 'Aydınlatma metnini okudum ve anladım.',
            'check2'  => 'Sağlık verileri dahil kişisel verilerimin bu araştırma kapsamında işlenmesine açık rıza veriyorum.',
            'accept'  => 'Kabul ediyorum, sohbete başla',
            'decline' => 'Kabul etmiyorum',
            'declined_title' => 'Onay vermediniz',
            'declined_body'  => APP_NAME . ' yalnızca onayınızla kullanılabilir. Hiçbir veriniz kaydedilmedi. Bu sayfayı kapatabilir ya da fikrinizi değiştirirseniz geri dönebilirsiniz.',
            'back'    => 'Geri dön',
        ],
    ];
}

function has_kvkk_consent(): bool {
    return !empty($_SESSION['kvkk_at']) && ($_SESSION['kvkk_version'] ?? '') === KVKK_VERSION;
}
