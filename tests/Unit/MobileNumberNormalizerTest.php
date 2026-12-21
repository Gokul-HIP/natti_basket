<?php

namespace Tests\Unit;

use App\Services\Auth\MobileNumberNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MobileNumberNormalizerTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function validFormats(): array
    {
        return [
            'bare ten digits' => ['6381987483'],
            'with spaces' => ['63819 87483'],
            'plus 91 compact' => ['+916381987483'],
            'plus 91 spaced' => ['+91 63819 87483'],
            'plus 91 dashed' => ['+91-63819-87483'],
            '91 without plus' => ['916381987483'],
            '0 prefix' => ['06381987483'],
            '091 prefix' => ['0916381987483'],
            'surrounding whitespace' => ['  +91 6381987483  '],
        ];
    }

    #[DataProvider('validFormats')]
    public function test_every_accepted_format_becomes_the_same_canonical_number(string $input): void
    {
        $normalizer = new MobileNumberNormalizer;

        $this->assertSame('+916381987483', $normalizer->canonical($input));
        $this->assertSame('+916381987483', $normalizer->normalize($input));
        $this->assertSame('+916381987483', $normalizer->forStorage($input));
        $this->assertSame('6381987483', $normalizer->nationalNumber($input));
        $this->assertSame('916381987483', $normalizer->toWhatsappDigits($input));
        $this->assertTrue($normalizer->isValidIndianMobile($input));
        $this->assertSame(['+916381987483', '916381987483', '6381987483'], $normalizer->lookupVariants($input));
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function invalidFormats(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'letters' => ['not-a-number'],
            'too short' => ['98765'],
            'too long' => ['981234567890123'],
            'starts with 5' => ['5123456789'],
            'wrong country code' => ['+14155552671'],
            'nine digits' => ['981234567'],
        ];
    }

    #[DataProvider('invalidFormats')]
    public function test_invalid_numbers_are_rejected_and_never_match_a_lookup(?string $input): void
    {
        $normalizer = new MobileNumberNormalizer;

        $this->assertNull($normalizer->canonical($input));
        $this->assertNull($normalizer->nationalNumber($input));
        $this->assertFalse($normalizer->isValidIndianMobile((string) $input));
        $this->assertSame([], $normalizer->lookupVariants($input));
    }

    public function test_storage_keeps_blank_values_and_does_not_invent_a_number_for_invalid_input(): void
    {
        $normalizer = new MobileNumberNormalizer;

        $this->assertNull($normalizer->forStorage(null));
        $this->assertSame('', $normalizer->forStorage('   '));
        $this->assertSame('98765', $normalizer->forStorage(' 98765 '));
    }

    public function test_search_pattern_is_only_built_for_a_full_number(): void
    {
        $normalizer = new MobileNumberNormalizer;

        $this->assertSame('%6381987483%', $normalizer->searchPattern('+91 63819 87483'));
        $this->assertNull($normalizer->searchPattern('63819'));
    }

    public function test_stored_variants_of_whatsapp_digits(): void
    {
        $this->assertSame(
            ['+916381987483', '916381987483', '6381987483'],
            (new MobileNumberNormalizer)->storedVariants('916381987483'),
        );
    }
}
