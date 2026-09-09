<?php

namespace Tests\Unit;

use App\Services\ContactSpamFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContactSpamFilterTest extends TestCase
{
    #[DataProvider('promotionalMessages')]
    public function test_it_quarantines_high_confidence_promotional_links(array $data): void
    {
        $this->assertSame(['promotional_link'], (new ContactSpamFilter)->reasons($data));
    }

    public static function promotionalMessages(): array
    {
        return [
            'reported promotion, with synthetic contact data' => [[
                'name' => 'Example',
                'email' => 'example@example.com.au',
                'phone' => '89990000000',
                'message' => 'Your $25,000 promo code unlocks the fun https://telegra.ph/Win-the-1000000-jackpot-today-Message-ID-example',
            ]],
            'Russian casino solicitation' => [['message' => 'Играй в казино! Бонус на первый депозит: https://example.com']],
            'Russian prize solicitation' => [['message' => 'Вы выиграли 25000 рублей! Заберите приз: https://example.com']],
            'English cash prize solicitation' => [['message' => 'Claim your $25,000 prize at https://example.com']],
            'bare telegra.ph link' => [['message' => 'Your $25,000 promo code unlocks the fun telegra.ph/example']],
            'www link' => [['message' => 'Free spins today www.example.com']],
            'protocol-relative link' => [['message' => 'Claim your jackpot: //example.com']],
            'bare Russian domain' => [['message' => 'Онлайн-казино: пример.рф']],
            'uppercase and zero-width characters' => [['message' => "FREE SP\u{200B}INS: HTTPS://EXAM\u{200B}PLE.COM"]],
            'HTML entities' => [['message' => 'Your &#36;25,000 promo&nbsp;code unlocks the fun https&#58;//example.com']],
            'HTML anchor' => [['message' => '<a href="https://example.com">Free spins!</a>']],
            'solicitation placed in name' => [['name' => 'Free spins now', 'message' => 'https://example.com']],
        ];
    }

    #[DataProvider('genericEnquiryTemplates')]
    public function test_it_quarantines_complete_owner_confirmed_templates(array $data): void
    {
        $this->assertSame(['generic_enquiry_template'], (new ContactSpamFilter)->reasons($data));
    }

    public static function genericEnquiryTemplates(): array
    {
        return [
            'reported guarantee template with synthetic contact data' => [[
                'name' => 'Пример',
                'email' => 'example@example.com',
                'phone' => '89990000000',
                'message' => 'Здравствуйте! Вопрос по теме: ваша услуга. Интересуют гарантии. Готов обсудить детали по телефону.',
            ]],
            'reported budget template with synthetic contact data' => [[
                'name' => 'Другой пример',
                'email' => 'another@example.org',
                'phone' => '+7 (999) 000-00-01',
                'message' => 'Добрый день! Нужен расчёт: условия сотрудничества. Важно уложиться в бюджет. Готов обсудить детали по телефону.',
            ]],
            'guarantee template without greeting' => [['message' => 'Вопрос по теме: ваша услуга. Интересуют гарантии. Готов обсудить детали по телефону.']],
            'budget template without greeting' => [['message' => 'Нужен расчёт: условия сотрудничества. Важно уложиться в бюджет. Готов обсудить детали по телефону.']],
            'uppercase, whitespace and е instead of ё' => [['message' => "  ДОБРЫЙ ДЕНЬ!\nНужен расчет:   условия сотрудничества.\tВажно уложиться в бюджет. Готов обсудить детали по телефону.  "]],
            'punctuation variants and no terminal punctuation' => [['message' => 'Здравствуйте, вопрос по теме — ваша услуга; интересуют гарантии! Готов обсудить детали по телефону']],
            'HTML entities and zero width characters' => [['message' => "Здравствуйте&#33; Вопрос по теме&#58; ваша услу\u{200B}га. Интересуют&nbsp;гарантии. Готов обсудить детали по телефону."]],
            'morning greeting' => [['message' => 'Доброе утро. Нужен расчёт: условия сотрудничества. Важно уложиться в бюджет. Готов обсудить детали по телефону.']],
            'evening greeting' => [['message' => 'Добрый вечер! Вопрос по теме: ваша услуга. Интересуют гарантии. Готов обсудить детали по телефону.']],
        ];
    }

    public function test_a_known_template_does_not_override_an_independent_promotional_link_reason(): void
    {
        $this->assertSame(['generic_enquiry_template', 'promotional_link'], (new ContactSpamFilter)->reasons([
            'name' => 'Free spins https://example.com',
            'message' => 'Вопрос по теме: ваша услуга. Интересуют гарантии. Готов обсудить детали по телефону.',
        ]));
    }

    #[DataProvider('ordinaryMessages')]
    public function test_it_preserves_ordinary_enquiries(array $data): void
    {
        $this->assertSame([], (new ContactSpamFilter)->reasons($data));
    }

    public static function ordinaryMessages(): array
    {
        return [
            'English kitten enquiry with link' => [['message' => 'Hello, is the kitten at https://example.com/kittens available?']],
            'foreign contact data' => [['name' => 'Robert', 'email' => 'example@example.com.au', 'phone' => '+61400000000', 'message' => 'I would like to adopt a kitten.']],
            'Russian promo question' => [['message' => 'Есть ли у вас промокод или скидка на котенка https://example.com/kittens?']],
            'English promo question including money' => [['message' => 'Does the $25 promo code apply to this kitten? https://example.com/kittens']],
            'thank you for a discount' => [['message' => 'Your $25 promo code worked, thank you! https://example.com/kittens']],
            'cat show victory' => [['message' => 'Наш кот выиграл на выставке, вот фото: https://example.com/show']],
            'kitten named Jackpot' => [['message' => 'Can I reserve the kitten named Jackpot? https://example.com/kittens/jackpot']],
            // A slug alone is not evidence of what the sender is promoting.
            'casino keyword inside an innocent URL' => [['message' => 'Это родители котенка: https://example.com/casino-bonus-free-spins']],
            'promotion keywords only inside URL' => [['message' => 'https://example.com/claim-your-jackpot']],
            'ordinary surname and domain' => [['name' => 'Casino', 'message' => 'Please send information about this kitten: https://example.com']],
            'promotion text without a link' => [['message' => 'Free spins! Claim your jackpot!']],
            'email is not a link' => [['message' => 'Free spins at example@example.com']],
            'subdomain email is not a link' => [['message' => 'Free spins at example@mail.example.com']],
            'file extension is not a link' => [['message' => 'Free spins in attachment photo.jpg']],
            'HTML ordinary enquiry' => [['message' => '<a href="https://example.com/casino">Интересует этот котенок</a>']],
            // These words are normal customer concerns, not sufficient spam evidence.
            'guarantees without the whole template' => [['message' => 'Здравствуйте! Интересуют гарантии. Готов обсудить детали по телефону.']],
            'budget without the whole template' => [['message' => 'Добрый день! Важно уложиться в бюджет. Готов обсудить детали по телефону.']],
            'cooperation enquiry' => [['message' => 'Здравствуйте! Интересуют условия сотрудничества. Готов обсудить детали по телефону.']],
            'callback request' => [['message' => 'Готов обсудить детали по телефону.']],
            'generic service enquiry without stock concern' => [['message' => 'Здравствуйте! Вопрос по теме: ваша услуга. Готов обсудить детали по телефону.']],
            'kitten enquiry with a stock guarantee concern' => [['message' => 'Здравствуйте! Вопрос по теме: ваш котёнок. Интересуют гарантии. Готов обсудить детали по телефону.']],
            'delivery enquiry with a stock budget concern' => [['message' => 'Добрый день! Нужен расчёт: доставка в Омск. Важно уложиться в бюджет. Готов обсудить детали по телефону.']],
            'health enquiry with a stock opening' => [['message' => 'Здравствуйте! Вопрос по теме: ваша услуга. Интересуют гарантии здоровья котёнка. Готов обсудить детали по телефону.']],
            // A complete template embedded in a specific enquiry is still accepted.
            'specific kitten question before a complete template' => [['message' => 'Сколько стоит котёнок Луна? Здравствуйте! Вопрос по теме: ваша услуга. Интересуют гарантии. Готов обсудить детали по телефону.']],
            'specific delivery question after a complete template' => [['message' => 'Добрый день! Нужен расчёт: условия сотрудничества. Важно уложиться в бюджет. Готов обсудить детали по телефону. Возможна доставка котёнка в Томск?']],
            'template only in contact name' => [['name' => 'Вопрос по теме: ваша услуга. Интересуют гарантии. Готов обсудить детали по телефону.', 'message' => 'Можно узнать стоимость?']],
            'short legitimate message does not need a kitten keyword' => [['message' => 'Здравствуйте, сколько стоит доставка?']],
            'empty form' => [[]],
        ];
    }
}
