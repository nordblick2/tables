<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Tables\Service;

use InvalidArgumentException;

/** Pure placeholder substitution; callers supply permission-checked column values. */
class TemplateCalculationService {
	/** @return array<string, int> */
	public function bind(string $template, array $columns): array {
		preg_match_all('/\{([^{}]+)\}/u', $template, $matches);
		if (preg_last_error() !== PREG_NO_ERROR || strpbrk(preg_replace('/\{[^{}]+\}/u', '', $template) ?? $template, '{}') !== false) {
			throw new InvalidArgumentException('Malformed template');
		}
		$bindings = [];
		foreach ($matches[1] as $name) {
			$ids = [];
			foreach ($columns as $id => $title) {
				if ($title === $name) {
					$ids[] = $id;
				}
			}
			if (count($ids) !== 1 || !is_int($ids[0])) {
				throw new InvalidArgumentException('Unknown or ambiguous column: ' . $name);
			}
			$bindings[$name] = $ids[0];
		}
		return $bindings;
	}

	/**
	 * Compile references against the current table schema. Only plain text,
	 * numbers and dates are supported initially; calculated sources are
	 * excluded so dependency cycles cannot be created.
	 *
	 * @param \OCA\Tables\Db\Column[] $columns
	 * @return array<string, int>
	 */
	public function bindColumns(string $template, array $columns, ?int $targetId = null): array {
		$titles = [];
		foreach ($columns as $column) {
			if ($column->getId() === $targetId) {
				continue;
			}
			if (!$this->isSupportedSource($column)) {
				continue;
			}
			$titles[$column->getId()] = $column->getTitle();
		}
		return $this->bind($template, $titles);
	}

	/** Only scalar source types are accepted; links and rich text are excluded. */
	public function isSupportedSource(\OCA\Tables\Db\Column $column): bool {
		return match ($column->getType()) {
			'text' => in_array($column->getSubtype(), ['', null, 'line', 'long'], true),
			'number', 'datetime' => true,
			default => false,
		};
	}

	/**
	 * Convert the Row2 cell-list representation into the lookup used by
	 * calculate(). A row can have sparse cells.
	 *
	 * @param list<array{columnId: int, value: mixed}> $cells
	 */
	public function calculateFromCells(string $template, array $bindings, array $cells): string {
		return $this->calculate($template, $bindings, array_column($cells, 'value', 'columnId'));
	}

	/** Values must be scalar or null; structured values require explicit formatting upstream. */
	public function calculate(string $template, array $bindings, array $values): string {
		$result = preg_replace_callback('/\{([^{}]+)\}/u', static function (array $match) use ($bindings, $values): string {
			if (!array_key_exists($match[1], $bindings)) {
				throw new InvalidArgumentException('Unbound placeholder: ' . $match[1]);
			}
			$value = $values[$bindings[$match[1]]] ?? null;
			if ($value === null) {
				return '';
			}
			if (!is_scalar($value)) {
				throw new InvalidArgumentException('Unsupported structured value');
			}
			return is_bool($value) ? ($value ? 'true' : 'false') : (string)$value;
		}, $template);
		if ($result === null) {
			throw new InvalidArgumentException('Invalid UTF-8 template');
		}
		return $result;
	}
	/**
	 * Whether a projection can expose a calculated column without exposing
	 * data from a source column outside the projection. Invalid bindings
	 * fail closed. This check is also needed for filters and sorting.
	 *
	 * @param int[] $visibleColumnIds
	 */
	public function canExpose(string $template, array $bindings, array $visibleColumnIds): bool {
		$matches = [];
		if (preg_match_all('/\{([^{}]+)\}/u', $template, $matches) === false
			|| strpbrk(preg_replace('/\{[^{}]+\}/u', '', $template) ?? $template, '{}') !== false) {
			return false;
		}
		foreach ($matches[1] as $name) {
			if (!isset($bindings[$name]) || !is_int($bindings[$name]) || !in_array($bindings[$name], $visibleColumnIds, true)) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Update a complete row in memory before persistence. Binding IDs are
	 * taken only from server-validated column settings.
	 *
	 * @param \OCA\Tables\Db\Column[] $columns
	 */
	public function calculateRow(\OCA\Tables\Db\Row2 $row, array $columns): void {
		foreach ($columns as $column) {
			if ($column->getType() !== 'text' || $column->getSubtype() !== 'template') {
				continue;
			}
			$settings = $column->getCustomSettingsArray();
			$template = $settings['template'] ?? null;
			$bindings = $settings['bindings'] ?? null;
			if (!is_string($template) || !is_array($bindings)) {
				throw new InvalidArgumentException('Invalid calculated column settings');
			}
			$row->insertOrUpdateCell([
				'columnId' => $column->getId(),
				'value' => $this->calculateFromCells($template, $bindings, $row->getData() ?? []),
			]);
		}
	}

	/**
	 * Compile user input on the server. Never trust client-supplied bindings.
	 * Preserve stable references when the template text has not changed.
	 *
	 * @param \OCA\Tables\Db\Column[] $columns
	 */
	public function compileSettings(array $settings, array $columns, ?int $targetId = null, array $previous = []): array {
		$template = $settings['template'] ?? null;
		if (!is_string($template) || trim($template) === '' || strlen($template) > 8192) {
			throw new InvalidArgumentException('Template must contain between 1 and 8192 bytes');
		}
		$eligible = [];
		foreach ($columns as $column) {
			if ($column->getId() !== $targetId
				&& $this->isSupportedSource($column)) {
				$eligible[] = $column->getId();
			}
		}
		if (($previous['template'] ?? null) === $template && is_array($previous['bindings'] ?? null)
			&& $this->canExpose($template, $previous['bindings'], $eligible)) {
			$settings['bindings'] = $previous['bindings'];
		} else {
			$settings['bindings'] = $this->bindColumns($template, $columns, $targetId);
		}
		return $settings;
	}

	/**
	 * Reject a view that exposes a calculated value without all its sources.
	 * Also reject calculated filters/sorts outside the visible projection.
	 *
	 * @param \OCA\Tables\Db\Column[] $columns
	 * @param int[] $visibleIds
	 * @param int[] $queryIds
	 */
	public function assertProjection(array $columns, array $visibleIds, array $queryIds = []): void {
		foreach ($columns as $column) {
			if ($column->getType() !== 'text' || $column->getSubtype() !== 'template') {
				continue;
			}
			$id = $column->getId();
			if (!in_array($id, $visibleIds, true) && !in_array($id, $queryIds, true)) {
				continue;
			}
			$settings = $column->getCustomSettingsArray();
			if (!in_array($id, $visibleIds, true)
				|| !is_string($settings['template'] ?? null)
				|| !is_array($settings['bindings'] ?? null)
				|| !$this->canExpose($settings['template'], $settings['bindings'], $visibleIds)) {
				throw new \OCA\Tables\Errors\PermissionError('Calculated column requires all source columns to be visible.');
			}
		}
	}

	/** Collect column references used by a view query, including hidden filters. */
	public function viewQueryIds(\OCA\Tables\Db\View $view): array {
		$ids = [];
		foreach ($view->getFilterArray() ?? [] as $group) {
			foreach ($group as $rule) {
				if (isset($rule['columnId'])) {
					$ids[] = (int)$rule['columnId'];
				}
			}
		}
		foreach ($view->getSortArray() ?? [] as $rule) {
			if (isset($rule['columnId'])) {
				$ids[] = (int)$rule['columnId'];
			}
		}
		return array_values(array_unique($ids));
	}

	/** Validate the projection and query together before reading or saving a view. */
	public function assertView(\OCA\Tables\Db\View $view, array $columns): void {
		$this->assertProjection($columns, array_map('intval', $view->getColumnIds()), $this->viewQueryIds($view));
	}

}
