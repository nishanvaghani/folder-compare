<?php

declare(strict_types=1);

namespace App\Tests\Diff;

use App\Diff\ChangeClassifier;
use App\Tests\TestCase;

/**
 * Cases taken from a real BOM revision (Rev B -> Rev C) where most "changes" were only
 * approved parts moving between the Manufacturer and Alt columns.
 */
final class ChangeClassifierTest extends TestCase
{
    private const TITLES = ['DesignItemId', 'Description', 'Manufacturer', 'Manufacturer PN', 'Designator', 'Quantity',
        'Alt Mfg 1', 'Alt Mfg 1 PN', 'Alt Mfg 2', 'Alt Mfg 2 PN'];

    private function classifier(): ChangeClassifier
    {
        return new ChangeClassifier(array_map(fn ($t) => ['col' => $t, 'title' => $t], self::TITLES));
    }

    /** @return list<string> */
    private static function kinds(array $result): array
    {
        return array_column($result['items'], 'kind');
    }

    public function testSamePartsReorderedWithPackagingSuffixesAreMinor(): void
    {
        $old = ['Manufacturer' => 'Intersil', 'Manufacturer PN' => 'ISL3173EIUZ', 'Designator' => 'U801', 'Quantity' => '1',
            'Alt Mfg 1' => 'Analog Devices Inc.', 'Alt Mfg 1 PN' => 'LTC2852IMS#PBF',
            'Alt Mfg 2' => 'Renesas Electronics Corporation', 'Alt Mfg 2 PN' => 'ISL3176EIUZ'];
        $new = ['Manufacturer' => 'Renesas', 'Manufacturer PN' => 'ISL3173EIUZ', 'Designator' => 'U801', 'Quantity' => '1',
            'Alt Mfg 1' => 'Renesas', 'Alt Mfg 1 PN' => 'ISL3176EIUZ-T',
            'Alt Mfg 2' => 'Analog Devices Inc.', 'Alt Mfg 2 PN' => 'LTC2852IMS#TPBF'];

        $result = $this->classifier()->classify($old, $new);

        self::assertSame(ChangeClassifier::LOW, $result['level']);
        self::assertEqualsCanonicalizing(['mfg_renamed', 'pn_variant', 'pn_variant', 'reordered'], self::kinds($result));
    }

    public function testReplacedMainPartIsImportant(): void
    {
        $old = ['Manufacturer' => 'Renesas Electronics Corporation', 'Manufacturer PN' => '553MILFT'];
        $new = ['Manufacturer' => 'onsemi', 'Manufacturer PN' => 'NB3L553DG',
            'Alt Mfg 1' => 'Renesas', 'Alt Mfg 1 PN' => '553MLFT', 'Alt Mfg 2' => 'Renesas', 'Alt Mfg 2 PN' => '553MLF'];

        $result = $this->classifier()->classify($old, $new);

        self::assertSame(ChangeClassifier::HIGH, $result['level']);
        self::assertSame('primary_replaced', $result['items'][0]['kind']);
        self::assertSame('553MILFT', $result['items'][0]['old']['pn'], '553MILFT and 553MLFT are different parts');
        self::assertSame(['primary_replaced', 'source_added', 'source_added'], self::kinds($result));
    }

    public function testAlternateBecomingMainPartIsMinor(): void
    {
        $old = ['Manufacturer' => 'TI', 'Manufacturer PN' => 'LM317', 'Alt Mfg 1' => 'ST', 'Alt Mfg 1 PN' => 'LM317T'];
        $new = ['Manufacturer' => 'ST', 'Manufacturer PN' => 'LM317T', 'Alt Mfg 1' => 'TI', 'Alt Mfg 1 PN' => 'LM317'];

        $result = $this->classifier()->classify($old, $new);

        self::assertSame(ChangeClassifier::LOW, $result['level']);
        self::assertSame(['primary_changed'], self::kinds($result));
    }

    public function testRemovedAlternateIsImportantAndAddedAlternateNeedsReview(): void
    {
        $base = ['Manufacturer' => 'Lattice', 'Manufacturer PN' => 'LCMXO2-2000HC-4TG100C'];

        $added = $this->classifier()->classify($base, $base + ['Alt Mfg 1' => 'Lattice', 'Alt Mfg 1 PN' => 'LCMXO2-2000HC-6TG100C']);
        $removed = $this->classifier()->classify($base + ['Alt Mfg 1' => 'Lattice', 'Alt Mfg 1 PN' => 'LCMXO2-2000HC-6TG100C'], $base);

        self::assertSame(ChangeClassifier::MEDIUM, $added['level']);
        self::assertSame(ChangeClassifier::HIGH, $removed['level']);
    }

    public function testFieldLevels(): void
    {
        $result = $this->classifier()->classify(
            ['DesignItemId' => 'PS_DC/DC_DPBW06F-12', 'Quantity' => '4', 'Description' => 'TCXO 19.6608MHz'],
            ['DesignItemId' => 'PS_DC/DC_MW_DPBW06F-12', 'Quantity' => '3', 'Description' => 'tcxo  19.6608MHz'],
        );

        $levels = array_column($result['items'], 'level', 'title');
        self::assertSame(['Quantity' => 'high', 'DesignItemId' => 'low', 'Description' => 'low'], $levels);
        self::assertSame('capitalisation / spacing only', $result['items'][2]['note']);
    }

    public function testPartNumberNormalisation(): void
    {
        self::assertSame('ISL3176EIUZ', ChangeClassifier::pnBase('ISL3176EIUZ-T'));
        self::assertSame('LTC2852IMS', ChangeClassifier::pnBase('LTC2852IMS#TPBF'));
        self::assertNotSame(ChangeClassifier::pnBase('553MILFT'), ChangeClassifier::pnBase('553MLFT'));
        self::assertSame(ChangeClassifier::mfgKey('Renesas Electronics Corporation'), ChangeClassifier::mfgKey('Renesas'));
        self::assertSame(ChangeClassifier::mfgKey('Analog Devices Inc.'), ChangeClassifier::mfgKey('Analog Devices'));
    }

    public function testRepeatedMfgColumnsAreRecognised(): void
    {
        // Layout used by other customers: MFG, MFG P/N, MFG (2), MFG P/N (2)
        $columns = array_map(fn ($t) => ['col' => $t, 'title' => $t], ['reference_designator', 'MFG', 'MFG P/N', 'MFG (2)', 'MFG P/N (2)']);
        $result = (new ChangeClassifier($columns))->classify(
            ['MFG' => 'VENKEL', 'MFG P/N' => 'CR0402-16W-1001FT', 'MFG (2)' => 'VISHAY', 'MFG P/N (2)' => 'CRCW04021K00FKED'],
            ['MFG' => 'VISHAY', 'MFG P/N' => 'CRCW04021K00FKED', 'MFG (2)' => 'VENKEL', 'MFG P/N (2)' => 'CR0402-16W-1001FT'],
        );

        self::assertSame(ChangeClassifier::LOW, $result['level']);
    }

    public function testManufacturerChangeIsMinorOnlyForKnownRenames(): void
    {
        $level = fn (string $from, string $to) => $this->classifier()->classify(
            ['Manufacturer' => $from, 'Manufacturer PN' => 'ABC123'],
            ['Manufacturer' => $to, 'Manufacturer PN' => 'ABC123'])['level'];

        self::assertSame(ChangeClassifier::LOW, $level('Linear Technology', 'Analog Devices Inc.'));
        self::assertSame(ChangeClassifier::LOW, $level('Texas Instruments', 'Texas Instruments Incorporated'));
        self::assertSame(ChangeClassifier::MEDIUM, $level('Yageo', 'Vishay'), 'unrelated company with the same PN needs review');
    }

    public function testLeadingZerosAreNotNumberFormatting(): void
    {
        self::assertTrue(ChangeClassifier::sameText('4', '4.0'));
        self::assertFalse(ChangeClassifier::sameText('00123', '123'));
    }
}
