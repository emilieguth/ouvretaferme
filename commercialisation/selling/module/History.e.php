<?php
namespace selling;

class History extends HistoryElement {

	public function canRead(): bool {
		return TRUE;
	}

	public static function getSelection(): array {

		return [
			'id',
			'event' => fn($e) => EventLib::ask($e['event']),
			'comment',
			'user' => ['firstName', 'lastName', 'visibility'],
			'date'
		];

	}

}
?>