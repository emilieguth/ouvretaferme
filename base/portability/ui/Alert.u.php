<?php
namespace portability;

class AlertUi {

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Request::requested' => s("L'archive est demandée."),

			default => NULL

		};

	}

}
?>
