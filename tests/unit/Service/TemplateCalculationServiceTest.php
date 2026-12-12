<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Tables\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Tables\Service\TemplateCalculationService;
use PHPUnit\Framework\TestCase;

class TemplateCalculationServiceTest extends TestCase {
	public function testCalculation(): void {
		$service = new TemplateCalculationService();
		$template = '{Vorname} {Name} - ({Abteilung})';
		$bindings = $service->bind($template, [12 => 'Vorname', 13 => 'Name', 14 => 'Abteilung']);
		$this->assertSame('Anna Müller - (IT)', $service->calculate($template, $bindings, [12 => 'Anna', 13 => 'Müller', 14 => 'IT']));
		$this->assertSame('Anna Schmidt - (IT)', $service->calculate($template, $bindings, [12 => 'Anna', 13 => 'Schmidt', 14 => 'IT']));
	}

	public function testLiteralAndEmptyValues(): void {
		$service = new TemplateCalculationService();
		$this->assertSame('{Other}/0//false', $service->calculate('{A}/{B}/{C}/{D}', ['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4], [1 => '{Other}', 2 => 0, 4 => false]));
	}

	public function testUnknownColumn(): void {
		$this->expectException(InvalidArgumentException::class);
		(new TemplateCalculationService())->bind('{Unknown}', [1 => 'Name']);
	}

	public function testAmbiguousColumn(): void {
		$this->expectException(InvalidArgumentException::class);
		(new TemplateCalculationService())->bind('{Name}', [1 => 'Name', 2 => 'Name']);
	}
	public function testSparseCellsAndRepeatedReferences(): void {
		$service = new TemplateCalculationService();
		$this->assertSame('Anna /  / Anna', $service->calculateFromCells(
			'{First} / {Last} / {First}',
			['First' => 12, 'Last' => 13],
			[['columnId' => 12, 'value' => 'Anna']],
		));
	}

	public function testMalformedTemplate(): void {
		$this->expectException(InvalidArgumentException::class);
		(new TemplateCalculationService())->bind('{First', [12 => 'First']);
	}

	public function testStructuredValueRejected(): void {
		$this->expectException(InvalidArgumentException::class);
		(new TemplateCalculationService())->calculate('{First}', ['First' => 12], [12 => ['Anna']]);
	}

	public function testProjectionRequiresEverySourceColumn(): void {
		$service = new TemplateCalculationService();
		$template = '{First} {Last}';
		$bindings = ['First' => 12, 'Last' => 13];

		$this->assertTrue($service->canExpose($template, $bindings, [12, 13, 14]));
		$this->assertFalse($service->canExpose($template, $bindings, [12, 14]));
		$this->assertFalse($service->canExpose($template, ['First' => 12], [12, 13, 14]));
		$this->assertFalse($service->canExpose('{First', $bindings, [12, 13]));
		$this->assertFalse($service->canExpose($template, ['First' => 12, 'Last' => '13'], [12, 13]));
	}

	public function testRowCalculationReplacesExistingResult(): void {
		$column = new \OCA\Tables\Db\Column();
		$column->setId(14);
		$column->setType('text');
		$column->setSubtype('template');
		$column->setCustomSettings(json_encode([
			'template' => '{First} {Last}',
			'bindings' => ['First' => 12, 'Last' => 13],
		], JSON_THROW_ON_ERROR));

		$row = new \OCA\Tables\Db\Row2();
		$row->addCell(12, 'Anna');
		$row->addCell(13, 'Müller');
		$row->addCell(14, 'Old result');
		$row->markAsLoaded();

		(new TemplateCalculationService())->calculateRow($row, [$column]);

		$this->assertSame([['columnId' => 14, 'value' => 'Anna Müller']], $row->getChangedCells());
	}

	/** @dataProvider numericTextProvider */
	public function testNumericLookingTextChangesArePersistable(string $before, string $after): void {
		$row = new \OCA\Tables\Db\Row2();
		$row->addCell(12, $before);
		$row->addCell(14, $before);
		$row->markAsLoaded();
		$column = new \OCA\Tables\Db\Column();
		$column->setId(14);
		$column->setType('text');
		$column->setSubtype('template');
		$column->setCustomSettings(json_encode(['template' => '{Code}', 'bindings' => ['Code' => 12]], JSON_THROW_ON_ERROR));
		$row->insertOrUpdateCell(['columnId' => 12, 'value' => $after]);
		(new TemplateCalculationService())->calculateRow($row, [$column]);
		$this->assertSame([$after, $after], array_column($row->getChangedCells(), 'value'));
	}

	public static function numericTextProvider(): array {
		return [['01', '1'], ['00123', '123'], ['1.00', '1.0'], ['0', '00']];
	}
}
