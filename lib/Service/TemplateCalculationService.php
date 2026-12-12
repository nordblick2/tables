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
			$type = $column->getType();
			if (!in_array($type, ['text', 'number', 'datetime'], true) || $column->getSubtype() === 'template') {
				continue;
			}
			$titles[$column->getId()] = $column->getTitle();
		}
		return $this->bind($template, $titles);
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
}
