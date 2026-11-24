<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Listings\ListingValidator;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;

final class ListingTest extends TestCase
{
    /** @return array<string,mixed> */
    public static function good(): array
    {
        return ['externalId' => 'stable-1','category' => '263','title' => 'Laptop α & β','description' => 'A laptop with original photographs.','price' => '100.00','currency' => 'EUR','district' => array_key_first(Taxonomy::bundled()->all()['districts']),'attributes' => ['condition' => '2'],'images' => ['https://cdn.example.com/laptop.jpg']];
    }
    public function testGoodListingAndAllReviewedCategoryRequiredAttributes(): void
    {
        $t = Taxonomy::bundled();
        self::assertCount(8, $t->all()['categories']);
        self::assertSame([], (new ListingValidator($t))->validate(self::good()));
        foreach ($t->all()['categories'] as $id => $cat) {
            $attrs = [];
            foreach ($cat['attributes'] as $key => $field) {
                if ($field['required']) {
                    $attrs[$key] = (string)array_key_first($field['values']);
                }
            }self::assertSame([], $t->validate((string)$id, $attrs));
        }
    }
    public function testCategorySpecificRequirements(): void
    {
        $t = Taxonomy::bundled();
        self::assertSame(['missing_attribute:bike-type'], $t->validate('163', ['condition' => '2']));
        self::assertSame(['missing_attribute:size'], $t->validate('2282', ['condition' => '2']));
    }
    public function testValuesAreNotInterchangedAcrossCategories(): void
    {
        self::assertContains('unknown_attribute:bike-type', Taxonomy::bundled()->validate('263', ['condition' => '2','bike-type' => '10']));
    }
    public function testUnknownCategoryRejected(): void
    {
        $this->expectException(IntegrationException::class);
        Taxonomy::bundled()->category('999999');
    }
    /** @return array<string,array{string,mixed,string}> */
    public static function bad(): array
    {
        return ['missing_condition' => ['attributes',[],'missing_attribute:condition'],'wrong_condition' => ['attributes',['condition' => '999'],'invalid_attribute:condition'],'link' => ['description','Visit https://example.com','contact_or_link:description'],'bare_link' => ['description','See example.com','contact_or_link:description'],'email' => ['description','Ask seller@example.com','contact_or_link:description'],'phone' => ['description','Call +357 99123456','contact_or_link:description'],'platform_name' => ['description','Find us on Bazaraki','platform_name_in_description'],'stop' => ['title','Urgent laptop','title_stop_word'],'stop_greek' => ['title','Προς πώληση laptop','title_stop_word'],'html' => ['title','<script>alert(1)</script>','html_not_allowed:title'],'long' => ['title',str_repeat('α', 71),'text_too_long:title'],'negative' => ['price','-1.00','invalid_price'],'zero' => ['price','0.00','invalid_price'],'currency' => ['currency','USD','unsupported_currency'],'district' => ['district','99999999','invalid_district'],'image' => ['images',['https://127.0.0.1/image.jpg'],'invalid_image_url'],'images_missing' => ['images',[],'missing_images'],'control' => ['description',"text\x01",'invalid_encoding:description']];
    }
    #[DataProvider('bad')]
    public function testPolicyFailures(string $field, mixed $value, string $expected): void
    {
        $listing = self::good();
        $listing[$field] = $value;
        self::assertContains($expected, (new ListingValidator(Taxonomy::bundled()))->validate($listing));
    }
    public function testStopWordsHaveBoundaries(): void
    {
        $listing = self::good();
        $listing['title'] = 'Pricewater model';
        self::assertNotContains('title_stop_word', (new ListingValidator(Taxonomy::bundled()))->validate($listing));
    }
}
