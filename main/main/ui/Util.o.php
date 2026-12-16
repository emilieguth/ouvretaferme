<?php
namespace main;

class UtilObserverUi {

	public static function isAsteriskInfoVisible(int $maxSeniority): bool {

		try {

			// La propriété est déclarée nullable et n'est posée que par `ConnectionLib::getOnline()`,
			// qui ne tourne pas hors d'une requête : un rendu en ligne de commande la lirait à NULL.
			$eUser = MainSetting::$onlineUser ?? new \user\User();

			return (
				$eUser->empty() or
				$eUser['seniority'] <= $maxSeniority
			);

		} catch(\Exception) {
			return TRUE;
		}

	}

}
?>
