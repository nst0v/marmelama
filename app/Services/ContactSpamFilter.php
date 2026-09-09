<?php

namespace App\Services;

class ContactSpamFilter
{
    // Bare domains use common public suffixes so ordinary filenames are not links.
    private const LINK_PATTERN = <<<'REGEX'
~(?<![\p{L}\p{N}_@.\-])(?:(?:https?://|//|www\.)[^\s<>"']+|(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.)+(?:com|net|org|ru|рф|ph|io|co|me|info|biz|cc|online|site|xyz|club|top|pro|fun|bet|casino|app|dev|uk|au|de)(?![\p{L}\p{N}-])(?:[/?#][^\s<>"']*)?)~u
REGEX;

    /**
     * Return explainable quarantine reasons, never a judgement based on language,
     * a contact's country, or the mere presence of a link.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public function reasons(array $data): array
    {
        $reasons = $this->isGenericEnquiryTemplate($data['message'] ?? '')
            ? ['generic_enquiry_template']
            : [];
        $text = $this->normalize(($data['name'] ?? '')."\n".($data['message'] ?? ''));
        $prose = preg_replace(self::LINK_PATTERN, ' ', $text, -1, $linkCount);

        if ($linkCount === 0 || $prose === null) {
            return $reasons;
        }

        // URL paths often contain arbitrary names; do not score their keywords.
        $prose = preg_replace('/\s+/u', ' ', strip_tags($prose)) ?? '';

        $gamblingPromotion = $this->matches(
            '/(*UCP)\b(?:online casino|casino bonus|free spins|no[ -]deposit bonus|онлайн[ -]казино|бездепозитн(?:ый|ого) бонус|фриспин(?:ы|ов))\b/u',
            $prose,
        ) || $this->matches(
            '/(*UCP)\b(?:casino|slots|казино|слот(?:ы|ах|ов))\b.{0,80}\b(?:bonus|deposit|register|sign up|play now|бонус\p{L}*|депозит\p{L}*|регистр\p{L}*)\b/u',
            $prose,
        ) || $this->matches(
            '/(*UCP)\b(?:play now|play and win|играй(?:те)?|играть|получи(?:те)? бонус)\b.{0,80}\b(?:casino|slots|казино|слот(?:ы|ах|ов))\b/u',
            $prose,
        ) || $this->matches(
            '/(*UCP)\b(?:win|claim|unlock|выиграй(?:те)?|забери(?:те)?|сорви(?:те)?)\b.{0,50}\b(?:jackpot|cash prize|джекпот\p{L}*|денежный приз)\b/u',
            $prose,
        );

        $hasMoney = $this->matches('/(?:[$€£]\s*\d|\d[\d\s.,]*\s*(?:usd|eur|dollars?|руб(?:лей|ля|ль)?\.?|₽))(?!\p{L})/u', $prose);
        $moneyPromotion = $hasMoney && ($this->matches(
            '/(*UCP)\bpromo\s*code\s+unlocks\b/u',
            $prose,
        ) || $this->matches(
            '/(*UCP)\b(?:claim|redeem|activate)\b.{0,60}\b(?:bonus|prize|reward|promo\s*code)\b/u',
            $prose,
        ) || $this->matches(
            '/(*UCP)\b(?:you(?:\s+have|[’\x{27}]ve)?\s+won|вы выиграли|ваш выигрыш|забери(?:те)?\s+(?:свой\s+)?(?:выигрыш|приз|бонус))\b/u',
            $prose,
        ));

        return $gamblingPromotion || $moneyPromotion ? [...$reasons, 'promotional_link'] : $reasons;
    }

    private function isGenericEnquiryTemplate(string $message): bool
    {
        $message = str_replace('ё', 'е', $this->normalize($message));
        $message = trim(preg_replace('/[\p{P}\s]+/u', ' ', $message) ?? '');

        // Only these complete, owner-confirmed templates are known spam. Matching
        // fragments or generic budget/guarantee words would quarantine real leads.
        return $this->matches(
            '/\A(?:(?:здравствуйте|добрый день|доброе утро|добрый вечер) )?'
            .'(?:вопрос по теме ваша услуга интересуют гарантии|нужен расчет условия сотрудничества важно уложиться в бюджет)'
            .' готов обсудить детали по телефону\z/u',
            $message,
        );
    }

    private function normalize(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/\p{Cf}/u', '', $value) ?? $value;
        $value = preg_replace('/[\p{Z}\s]+/u', ' ', $value) ?? $value;

        return mb_strtolower($value, 'UTF-8');
    }

    private function matches(string $pattern, string $text): bool
    {
        return preg_match($pattern, $text) === 1;
    }
}
