<?php
namespace financialYear;

/**
 * Ce que l'écran de clôture dit d'une vérification déclarée par l'utilisateur.
 *
 * La décision — la situation a-t-elle changé — appartient au Lib, qui la rend sans un mot. La
 * phrase, elle, vit ici.
 */
class CheckUi {

	/**
	 * Ce qui a changé depuis la coche, en une phrase.
	 *
	 * C'est elle qui fait la valeur de la coche : sans elle, un point coché resterait replié sur
	 * des chiffres périmés, et l'utilisateur clôturerait un exercice en croyant l'avoir vérifié.
	 */
	public function getChangeMessage(array $before, array $after, string $checkedAt, bool $hasTotal): string {

		// Le total n'est nommé que lorsque la carte en affiche un. Ailleurs — comptes de TVA,
		// cotisations sociales — la signature en dérive un en sommant les lignes, ce qui additionne
		// parfois une charge et une dette : un chiffre bon pour détecter un changement, mais que
		// l'utilisateur n'a jamais vu et ne peut pas vérifier. On dit alors ce qu'on sait, et rien
		// de plus.
		if($hasTotal and ($before['total'] ?? NULL) !== ($after['total'] ?? NULL)) {

			$change = s("Le total est passé de {before} à {after}", [
				'before' => \util\TextUi::money($before['total'] ?? 0),
				'after' => \util\TextUi::money($after['total'] ?? 0),
			]);

		} else if(($before['stated'] ?? NULL) !== ($after['stated'] ?? NULL)) {

			// Sur un point à pièce extérieure, ce qui bouge le plus souvent n'est pas la comptabilité
			// mais le chiffre relevé sur le document. Le dire vaut mieux que « l'information a
			// changé », qui laisse chercher où.
			$change = s("Le montant relevé sur votre document est passé de {before} à {after}", [
				'before' => \util\TextUi::money($before['stated'] ?? 0),
				'after' => \util\TextUi::money($after['stated'] ?? 0),
			]);

		} else if(($before['lines'] ?? 0) !== ($after['lines'] ?? 0)) {

			$change = p(
				"La liste est passée de {before} à {after} ligne",
				"La liste est passée de {before} à {after} lignes",
				$after['lines'] ?? 0,
				['before' => $before['lines'] ?? 0, 'after' => $after['lines'] ?? 0]
			);

		} else {

			$change = s("L'information a changé");

		}

		return $change.' '.s("depuis votre vérification du {date}.", [
			'date' => \util\DateUi::numeric($checkedAt, \util\DateUi::DATE),
		]);

	}

}
?>
