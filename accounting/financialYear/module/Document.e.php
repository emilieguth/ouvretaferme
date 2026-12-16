<?php
namespace financialYear;

class Document extends DocumentElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function isProcessing(): bool {

		return $this->notEmpty() and
			in_array($this['generation'], [Document::NOW, Document::PROCESSING, Document::WAITING]) and
			$this['createdAt'] > date('Y-m-d H:i', \Clock::shift('10 minutes ago'))
			;

	}

	public static function getYearlyType(string $kind, int $year): string {
		return $kind.'-'.$year;
	}

	public static function getYear(string $type): ?int {
		return self::parseYearly($type)['year'];
	}

	public static function getKind(string $type): string {
		return self::parseYearly($type)['kind'];
	}

	public static function isType(string $type): bool {
		return (in_array($type, DocumentLib::getTypes(), TRUE) or self::getYear($type) !== NULL);
	}

	private static function parseYearly(string $type): array {

		$kinds = implode('|', array_map(fn(string $kind) => preg_quote($kind, '/'), DocumentLib::YEARLY));

		if(preg_match('/^('.$kinds.')-([0-9]{4})$/', $type, $match) === 1) {
			return ['kind' => $match[1], 'year' => (int)$match[2]];
		}

		return ['kind' => $type, 'year' => NULL];

	}
}
?>
