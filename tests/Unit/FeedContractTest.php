<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Feed\{FeedContract, StreamingXmlWriter};

final class FeedContractTest extends TestCase
{
    /** Deliberately fictitious transport names, never a Bazaraki sample.
     * @return array<string,mixed>
     */
    public static function profile(): array
    {
        return ['version' => 'synthetic-only-1', 'source' => 'urn:stpi:synthetic-only', 'root' => 'test_items', 'item' => 'test_item',
            'fields' => ['externalId' => 'test_id', 'category' => 'test_category', 'title' => 'test_title', 'description' => 'test_description', 'price' => 'test_price', 'district' => 'district', 'currency' => 'test_currency'],
            'imagesContainer' => 'test_images', 'image' => 'test_image', 'attributesContainer' => 'test_attributes'];
    }

    public function testBundledContractStillCannotProduceGuessedBazarakiXml(): void
    {
        self::assertFalse(FeedContract::fromSettings([])->isComplete());
        self::assertFalse(FeedContract::fromSettings(['xmlContract' => null])->isComplete());
        self::assertFalse(FeedContract::bundled()->describe()['operatorVerified']);
    }

    public function testReferenceUrlNeverBecomesOperatorVerification(): void
    {
        $profile = self::profile();
        $profile['source'] = 'https://www.bazaraki.com/business-xml-guide/';
        $contract = FeedContract::validateProfile($profile);
        self::assertSame('merchant_provided', $contract->provenance);
        self::assertFalse($contract->confirmed);
        self::assertFalse($contract->isComplete());
        self::assertFalse($contract->describe()['operatorVerified']);
    }

    public function testBooleanWithoutMatchingFingerprintDoesNotAuthorizeGeneration(): void
    {
        $this->expectExceptionMessage('xml_contract_confirmation_required');
        FeedContract::fromSettings(['xmlContract' => self::profile(), 'xmlContractConfirmed' => true])->requireComplete();
    }

    public function testConfirmationOnlyAppliesToExactProfileIncludingFieldOrder(): void
    {
        $profile = self::profile();
        $hash = FeedContract::validateProfile($profile)->fingerprint();
        $settings = ['xmlContract' => $profile, 'xmlContractConfirmed' => true, 'xmlContractConfirmedHash' => $hash];
        self::assertTrue(FeedContract::fromSettings($settings)->isComplete());
        $settings['xmlContract']['fields']['price'] = 'changed_price';
        self::assertFalse(FeedContract::fromSettings($settings)->isComplete());
        $settings['xmlContract'] = $profile;
        $settings['xmlContract']['fields'] = array_reverse($profile['fields'], true);
        self::assertFalse(FeedContract::fromSettings($settings)->isComplete());
        $settings['xmlContract'] = $profile;
        $settings['xmlContractConfirmed'] = false;
        self::assertFalse(FeedContract::fromSettings($settings)->isComplete());
    }

    public function testOptionalAttrsDefaultIsNormalizedBeforeFingerprint(): void
    {
        $profile = self::profile();
        unset($profile['attributesContainer']);
        $a = FeedContract::validateProfile($profile);
        $profile['attributesContainer'] = 'attrs';
        self::assertSame($a->fingerprint(), FeedContract::validateProfile($profile)->fingerprint());
    }

    /** @return iterable<string,array{array<string,mixed>}> */
    public static function invalidProfiles(): iterable
    {
        foreach (['root', 'item', 'imagesContainer', 'image', 'source', 'version', 'fields'] as $key) {
            $profile = self::profile();
            unset($profile[$key]);
            yield 'missing '.$key => [$profile];
        }
        foreach (['../escape', 'tag:namespace', 'bad><injection', 'two words', '1startsWithDigit', str_repeat('a', 65)] as $tag) {
            $profile = self::profile();
            $profile['root'] = $tag;
            yield 'unsafe tag '.$tag => [$profile];
        }
        foreach (['javascript:alert(1)', 'file:///tmp/private', 'https://user:password@example.com/schema', "https://example.com/\nsecret", 'https:///missing-host'] as $source) {
            $profile = self::profile();
            $profile['source'] = $source;
            yield 'unsafe source '.$source => [$profile];
        }
        $profile = self::profile();
        $profile['operatorVerified'] = true;
        yield 'no self-certified operator verification' => [$profile];
        $profile = self::profile();
        $profile['fields']['secret'] = 'private';
        yield 'unknown source field' => [$profile];
        $profile = self::profile();
        $profile['fields']['price'] = $profile['fields']['title'];
        yield 'duplicate sibling element' => [$profile];
        $profile = self::profile();
        $profile['imagesContainer'] = $profile['fields']['title'];
        yield 'container collides with field' => [$profile];
        $profile = self::profile();
        $profile['fields']['title'] = ['nested'];
        yield 'non-string tag' => [$profile];
        $profile = self::profile();
        $profile['attributesContainer'] = false;
        yield 'non-string attrs' => [$profile];
        $profile = self::profile();
        $profile['version'] = str_repeat('x', 101);
        yield 'oversized version' => [$profile];
        $profile = self::profile();
        $profile['source'] = 'https://example.com/'.str_repeat('x', 513);
        yield 'oversized reference' => [$profile];
        $profile = self::profile();
        $profile['version'] = "invalid\xFF";
        yield 'invalid UTF8' => [$profile];
    }

    #[DataProvider('invalidProfiles')]
    public function testInvalidProfilesAreRejectedWithoutHttpOrFilesystemAccess(array $profile): void
    {
        $this->expectException(IntegrationException::class);
        FeedContract::validateProfile($profile);
    }

    public function testConfirmedMerchantProfileProducesRoundTripXmlWithItsOwnTags(): void
    {
        $profile = self::profile();
        $contract = FeedContract::fromSettings(['xmlContract' => $profile, 'xmlContractConfirmed' => true,
            'xmlContractConfirmedHash' => FeedContract::validateProfile($profile)->fingerprint()]);
        $path = tempnam(sys_get_temp_dir(), 'stpi-bazaraki-profile-');
        self::assertNotFalse($path);
        try {
            $listing = ListingTest::good();
            $listing['description'] = 'Ελληνικά & <literal> ]]> text';
            self::assertSame(1, (new StreamingXmlWriter())->write($path, [$listing], $contract));
            $xml = new \DOMDocument();
            self::assertTrue($xml->load($path, LIBXML_NONET));
            $xpath = new \DOMXPath($xml);
            self::assertSame(1, $xpath->query('/test_items/test_item')->length);
            self::assertSame($listing['description'], $xpath->evaluate('string(/test_items/test_item/test_description)'));
            self::assertSame('2', $xpath->evaluate('string(/test_items/test_item/test_attributes/condition)'));
            self::assertSame($listing['images'][0], $xpath->evaluate('string(/test_items/test_item/test_images/test_image)'));
            self::assertSame('EUR', $xpath->evaluate('string(/test_items/test_item/test_currency)'));
        } finally {
            unlink($path);
        }
    }
}
