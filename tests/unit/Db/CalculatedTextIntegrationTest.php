<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Tables\Tests\Unit\Db;

use OCA\Tables\Db\ColumnMapper;
use OCA\Tables\Db\Row2Mapper;
use OCA\Tables\Db\RowSleeveMapper;
use OCA\Tables\Errors\PermissionError;
use OCA\Tables\Helper\CircleHelper;
use OCA\Tables\Helper\ColumnsHelper;
use OCA\Tables\Helper\UserHelper;
use OCA\Tables\Service\TemplateCalculationService;
use OCA\Tables\Tests\Unit\Database\DatabaseTestCase;
use Psr\Log\LoggerInterface;

class CalculatedTextIntegrationTest extends DatabaseTestCase {
	private Row2Mapper $mapper;
	private ColumnMapper $columns;
	private int $tableId;
	private int $sourceId;
	private int $targetId;
	private array $rowIds = [];

	protected function setUp(): void {
		parent::setUp();
		$logger = $this->createMock(LoggerInterface::class);
		$user = $this->createMock(UserHelper::class);
		$this->columns = new ColumnMapper($this->connectionAdapter, $logger);
		$this->mapper = new Row2Mapper('test_user', $this->connectionAdapter, $logger, $user,
			new RowSleeveMapper($this->connectionAdapter, $logger),
			new ColumnsHelper($user, $this->createMock(CircleHelper::class)), $this->columns);
		$this->tableId = $this->createTestTable()['id'];
		$this->sourceId = $this->createTestColumn($this->tableId, ['title' => 'Name', 'subtype' => 'line'])['id'];
		$this->targetId = $this->createTestColumn($this->tableId, [
			'title' => 'Display',
			'subtype' => 'template',
			'custom_settings' => json_encode(['template' => '{Name}!', 'bindings' => ['Name' => $this->sourceId]], JSON_THROW_ON_ERROR),
		])['id'];
		foreach (['Anna', 'Berta'] as $name) {
			$this->rowIds[] = $this->createTestRowWithData($this->tableId, [], [$this->sourceId => $name])['id'];
		}
	}

	protected function tearDown(): void {
		if (isset($this->tableId)) {
			foreach (['tables_row_cells_text', 'tables_row_sleeves', 'tables_columns', 'tables_tables'] as $table) {
				$qb = $this->connectionAdapter->getQueryBuilder();
				$field = $table === 'tables_tables' ? 'id' : 'table_id';
				if ($table === 'tables_row_cells_text') {
					$qb->delete($table)->where($qb->expr()->in('column_id', $qb->createNamedParameter([$this->sourceId, $this->targetId], \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT_ARRAY)));
				} else {
					$qb->delete($table)->where($qb->expr()->eq($field, $qb->createNamedParameter($this->tableId)));
				}
				$qb->executeStatement();
			}
		}
		parent::tearDown();
	}

	private function backfill(): void {
		$this->mapper->recalculateTemplateColumn($this->columns->find($this->targetId), $this->columns->findAllByTable($this->tableId), 'test_user');
	}

	private function results(): array {
		$rows = $this->mapper->findAll([$this->sourceId, $this->targetId], $this->tableId, userId: 'test_user');
		return array_map(fn ($row) => array_column($row->getData(), 'value', 'columnId')[$this->targetId] ?? null, $rows);
	}

	public function testBackfillAndTemplateChange(): void {
		$this->mapper->withTemplateWriteTransaction($this->tableId, fn () => $this->backfill());
		$this->assertSame(['Anna!', 'Berta!'], $this->results());
		$column = $this->columns->find($this->targetId);
		$this->mapper->withTemplateWriteTransaction($this->tableId, function () use ($column): void {
			$column->setCustomSettings(json_encode(['template' => 'Hello {Name}', 'bindings' => ['Name' => $this->sourceId]], JSON_THROW_ON_ERROR));
			$this->columns->update($column);
			$this->backfill();
		});
		$this->assertSame(['Hello Anna', 'Hello Berta'], $this->results());
	}

	public function testRollbackAfterBackfill(): void {
		try {
			$this->mapper->withTemplateWriteTransaction($this->tableId, function (): void {
				$this->backfill();
				throw new \RuntimeException('rollback sentinel');
			});
			$this->fail('Expected rollback');
		} catch (\RuntimeException $e) {
			$this->assertSame('rollback sentinel', $e->getMessage());
		}
		$this->assertSame([null, null], $this->results());
	}

	public function testHiddenSourceDeniesProjection(): void {
		$this->expectException(PermissionError::class);
		(new TemplateCalculationService())->assertProjection($this->columns->findAllByTable($this->tableId), [$this->targetId]);
	}

	public function testHiddenCalculatedFilterIsDenied(): void {
		$this->expectException(PermissionError::class);
		(new TemplateCalculationService())->assertProjection($this->columns->findAllByTable($this->tableId), [$this->sourceId], [$this->targetId]);
	}
	public function testSchemaCacheRefreshesAfterExternalUpdate(): void {
		$this->assertSame('Name', $this->columns->find($this->sourceId)->getTitle());
		$other = new ColumnMapper($this->connectionAdapter, $this->createMock(LoggerInterface::class));
		$source = $other->find($this->sourceId);
		$source->setTitle('Renamed');
		$other->update($source);
		$this->mapper->withTemplateWriteTransaction($this->tableId, function (): void {
			$this->assertSame('Renamed', $this->columns->find($this->sourceId)->getTitle());
			$this->backfill();
		});
		$this->assertSame(['Anna!', 'Berta!'], $this->results());
	}

	public function testRolledBackSchemaDoesNotRemainCached(): void {
		$this->columns->find($this->targetId);
		try {
			$this->mapper->withTemplateWriteTransaction($this->tableId, function (): void {
				$column = $this->columns->find($this->targetId);
				$column->setCustomSettings(json_encode(['template' => 'Changed {Name}', 'bindings' => ['Name' => $this->sourceId]], JSON_THROW_ON_ERROR));
				$this->columns->update($column);
				$this->backfill();
				throw new \RuntimeException('rollback schema');
			});
			$this->fail('Expected rollback');
		} catch (\RuntimeException $e) {
			$this->assertSame('rollback schema', $e->getMessage());
		}
		$this->assertSame('{Name}!', $this->columns->find($this->targetId)->getCustomSettingsArray()['template']);
		$this->assertSame([null, null], $this->results());
		$this->mapper->withTemplateWriteTransaction($this->tableId, fn () => $this->backfill());
		$this->assertSame(['Anna!', 'Berta!'], $this->results());
	}

	public function testColumnDeletionRollsBackCellsAndSchema(): void {
		$this->mapper->withTemplateWriteTransaction($this->tableId, fn () => $this->backfill());
		try {
			$this->mapper->withTemplateWriteTransaction($this->tableId, function (): void {
				$column = $this->columns->find($this->targetId);
				$this->mapper->deleteDataForColumn($column);
				$this->columns->delete($column);
				throw new \RuntimeException('rollback deletion');
			});
			$this->fail('Expected rollback');
		} catch (\RuntimeException $e) {
			$this->assertSame('rollback deletion', $e->getMessage());
		}
		$this->assertSame('template', $this->columns->find($this->targetId)->getSubtype());
		$this->assertSame(['Anna!', 'Berta!'], $this->results());
	}

	public function testCommittedColumnDeletionRemovesOnlyDerivedCells(): void {
		$this->mapper->withTemplateWriteTransaction($this->tableId, fn () => $this->backfill());
		$this->mapper->withTemplateWriteTransaction($this->tableId, function (): void {
			$column = $this->columns->find($this->targetId);
			$this->mapper->deleteDataForColumn($column);
			$this->columns->delete($column);
		});
		$rows = $this->mapper->findAll([$this->sourceId], $this->tableId, userId: 'test_user');
		$this->assertSame(['Anna', 'Berta'], array_map(fn ($row) => array_column($row->getData(), 'value', 'columnId')[$this->sourceId], $rows));
		$qb = $this->connectionAdapter->getQueryBuilder();
		$qb->select($qb->func()->count('*'))->from('tables_row_cells_text')
			->where($qb->expr()->eq('column_id', $qb->createNamedParameter($this->targetId)));
		$this->assertSame(0, (int)$qb->executeQuery()->fetchOne());
		$this->expectException(\OCP\AppFramework\Db\DoesNotExistException::class);
		$this->columns->find($this->targetId);
	}
}
