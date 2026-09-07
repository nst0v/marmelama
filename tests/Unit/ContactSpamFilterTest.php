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
            'empty form' => [[]],
        ];
    }
}
