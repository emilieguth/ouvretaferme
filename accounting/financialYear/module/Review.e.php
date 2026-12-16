<?php
namespace financialYear;

class Review extends ReviewElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public static function properties(\PropertyList $l): void {

		// Une clé de question se lit dans le référentiel de l'exercice, qui écarte les questions d'une
		// autre forme juridique : le POST est contournable, la liste affichée ne prouve rien.
		$l->property('questionKey')
			->addAfterCheck('known', function(string $questionKey): bool {

				return array_key_exists($questionKey, ReviewLib::getQuestions(\structure\Structure::getConnected(), $this['financialYear']));

			});

		// Le schéma convertit un champ absent en FALSE, et toute valeur non vide en TRUE : sans cette
		// étape, un envoi sans réponse enregistrerait « Je n'ai pas vérifié ».
		$l->property('verified')
			->addBeforeCast('given', fn(mixed $value): bool => in_array($value, ['0', '1', 0, 1, TRUE, FALSE], TRUE));

	}

}
?>
