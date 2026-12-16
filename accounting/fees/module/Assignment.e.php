<?php
namespace fees;

class Assignment extends AssignmentElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public static function properties(\PropertyList $l): void {

		// L'écriture et le bénéficiaire sont relus dans la base de la structure : un identifiant inconnu n'est pas compté
		$l->property('operation')
			->addAfterCheck('unknown', function(\journal\Operation &$eOperation): bool {

				$eOperation = \journal\OperationLib::getById($eOperation['id']);
				return $eOperation->notEmpty();

			});

		$l->property('thirdParty')
			->addAfterCheck('unknown', function(\thirdParty\ThirdParty &$eThirdParty): bool {

				$eThirdParty = \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);
				return $eThirdParty->notEmpty();

			});

	}

}
?>
