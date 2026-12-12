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
