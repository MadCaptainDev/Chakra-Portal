<?php

namespace Tests\Unit;

use App\Support\ContentStyle;
use PHPUnit\Framework\TestCase;

class ContentStyleTest extends TestCase
{
    public function test_titles_name_the_type(): void
    {
        $this->assertSame('rating-ranking', ContentStyle::fromTitle('Janet - Rating 5 baby foods'));
        $this->assertSame('montage', ContentStyle::fromTitle('SVA - Khadi Cotton Saree (Reel Content)'));
        $this->assertSame('montage', ContentStyle::fromTitle('SW - Anarkali Kurti Set'));
        $this->assertSame('talking-head', ContentStyle::fromTitle('Surya’s - Customer Review'));
        $this->assertSame('talking-head', ContentStyle::fromTitle('Riya - Dusky Girls lipstick'));
        $this->assertNull(ContentStyle::fromTitle('SDA Mobiles'));
    }

    public function test_an_untagged_script_is_read_from_its_text(): void
    {
        $this->assertSame('listicle', ContentStyle::fromScript('Janet - Cravings', 'Hook: Top 5 cravings in pregnancy and what they mean'));
        $this->assertSame('rating-ranking', ContentStyle::fromScript('Janet - Foods', 'I am giving each of these foods a rating out of 10'));
        $this->assertSame('talking-head', ContentStyle::fromScript('Janet - Cravings', 'Doctor explains why cravings happen in the first trimester.'));
        $this->assertNull(ContentStyle::fromScript('Untitled', ''));
    }
}
