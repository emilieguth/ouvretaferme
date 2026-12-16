<?php
namespace overview;

Class AlertUi {
	public static function getError(string $fqn): mixed {

		return match($fqn) {

			'Pdf::fileLocked' => s("Ce PDF est déjà en cours de création. Réessayez dans quelques secondes."),

			default => null

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			default => null

		};

	}

}
