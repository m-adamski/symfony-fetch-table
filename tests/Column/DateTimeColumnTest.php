<?php

namespace Adamski\Bundle\FetchTableBundleTests\Column;

use Adamski\Bundle\FetchTableBundle\Column\DateTimeColumn;
use PHPUnit\Framework\TestCase;

class DateTimeColumnTest extends TestCase {
    public function testRender(): void {
        $dateTimeColumn = new DateTimeColumn();
        $dateTimeColumn->setConfig([
            "label"  => "DateTime",
            "format" => "Y-m-d H:i:s",
        ]);

        $this->assertEquals("2024-01-01 00:00:00", $dateTimeColumn->render("column", new \DateTime("2024-01-01 00:00:00")));
    }

    public function testRenderReturnsEmptyStringForNull(): void {
        $dateTimeColumn = new DateTimeColumn();
        $dateTimeColumn->setConfig(["label" => "DateTime"]);

        $this->assertSame("", $dateTimeColumn->render("column", null));
    }

    public function testRenderThrowsExceptionForInvalidValue(): void {
        $dateTimeColumn = new DateTimeColumn();
        $dateTimeColumn->setConfig(["label" => "DateTime"]);

        $this->expectException(\InvalidArgumentException::class);

        $dateTimeColumn->render("column", "2024-01-01");
    }
}
