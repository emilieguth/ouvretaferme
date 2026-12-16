<?php
namespace quotation;

/**
 * Le journal des confirmations : chaque fois qu'une structure passe sur ses prix
 * et les valide.
 *
 * Distinct de `Suggestion.origin = MANUAL`, qui ne dit qu'une chose : « ce
 * prix-ci a été tapé ». Un producteur qui relit ses cinquante lignes, les trouve
 * justes et confirme sans rien corriger n'écrit aucun MANUAL — il a pourtant
 * participé, et c'est ce que cette table enregistre.
 *
 * Trois écrivains : la validation du formulaire (`confirm()`, sans cotation), le suivi
 * de nuit (`confirmQuotation()`, sans auteur) et le tunnel Contribuer (`contribute()`).
 *
 * Sert à trois choses :
 *
 *   - la **réciprocité douce** : qui accède au détail des résultats. Une
 *     structure qui a délégué la mise à jour y a droit aussi, puisqu'elle
 *     alimente les relevés de prix en continu.
 *   - dater la dernière confirmation, pour la relance à échéance.
 *   - dire quelle ferme a répondu à la collecte d'un réseau (`CollectLib::addAnswers()`).
 *
 * Contrairement au modèle mensuel, une ligne est ajoutée à **chaque**
 * confirmation plutôt que mise à jour : sans mois pour la borner, c'est la suite
 * des dates qui raconte l'assiduité d'une structure.
 */
class SubmissionLib extends SubmissionCrud {

	public static function confirm(\structure\Structure $eStructure, \Collection $cQuotation): void {

		$prices = 0;

		foreach($cQuotation as $eQuotation) {
			$prices += (int)$eQuotation['eQuotationSuggestionPrivate']->notEmpty() + (int)$eQuotation['eQuotationSuggestionPro']->notEmpty();
		}

		self::push(new Submission([
			'structure' => $eStructure,
			'quotations' => $cQuotation->count(),
			'prices' => $prices,
			'confirmedAt' => \Clock::date(),
			'confirmedBy' => \user\ConnectionLib::getOnline(),
		]));

	}

	/**
	 * Journalise la confirmation d'une seule cotation.
	 *
	 * Écrite par la mise à jour automatique de nuit, qui ne touche qu'une cotation
	 * à la fois. C'est ce qui permet de dater la validité d'un prix ligne à ligne,
	 * là où une confirmation manuelle porte sur tout le formulaire d'un coup et
	 * laisse donc la cotation à NULL.
	 */
	public static function confirmQuotation(\structure\Structure $eStructure, Quotation $eQuotation): void {

		self::push(new Submission([
			'structure' => $eStructure,
			'quotation' => $eQuotation,
			'quotations' => 1,
			'prices' => 1,
			'confirmedAt' => \Clock::date(),
			'confirmedBy' => NULL,
		]));

	}

	/**
	 * La cotation est posée : une ligne sans cotation est la marque d'une validation du
	 * formulaire. `confirmedBy` est l'utilisateur qui vient de s'inscrire, là où le suivi de
	 * nuit laisse NULL.
	 */
	public static function contribute(\structure\Structure $eStructure, \Collection $cQuotation, \user\User $eUser): void {

		foreach($cQuotation as $eQuotation) {

			self::push(new Submission([
				'structure' => $eStructure,
				'quotation' => $eQuotation,
				'quotations' => 1,
				'prices' => $eQuotation['prices'],
				'confirmedAt' => \Clock::date(),
				'confirmedBy' => $eUser,
			]));

		}

	}

	/**
	 * Enregistre une confirmation, en écrasant celle du jour s'il y en a une.
	 *
	 * Une structure qui se reprend dans la journée ne doit pas laisser deux traces :
	 * c'est le même geste, corrigé. La recherche se fait ici et non par un ON
	 * DUPLICATE KEY, parce que l'unicité porte sur une colonne nullable — MySQL tient
	 * deux NULL pour distincts, et la confirmation globale, qui n'a pas de cotation,
	 * échapperait donc à la contrainte.
	 */
	private static function push(Submission $eSubmission): void {

		$mSubmission = Submission::model()
			->select(['id'])
			->whereStructure($eSubmission['structure'])
			->whereConfirmedAt($eSubmission['confirmedAt']);

		$eQuotation = $eSubmission['quotation'] ?? NULL;

		($eQuotation === NULL or $eQuotation->empty()) ?
			$mSubmission->whereQuotation(NULL) :
			$mSubmission->whereQuotation($eQuotation);

		$eSubmissionExisting = $mSubmission->get();

		if($eSubmissionExisting->exists()) {

			Submission::model()->update($eSubmissionExisting, $eSubmission->extracts(['quotations', 'prices', 'confirmedBy']));

			return;

		}

		// Deux envois concurrents du formulaire passent tous les deux la lecture du
		// dessus. Le doublon dit que l'autre requête vient d'écrire la confirmation du
		// jour : on relit et on écrase, ce que la branche du dessus aurait fait si
		// elle l'avait vue. C'est le même geste, corrigé.
		try {
			Submission::model()->insert($eSubmission);
		}
		catch(\DuplicateException) {

			$eSubmissionExisting = $mSubmission->get();

			if($eSubmissionExisting->exists()) {
				Submission::model()->update(
					$eSubmissionExisting,
					$eSubmission->extracts(['quotations', 'prices', 'confirmedBy'])
				);
			}

		}

	}

	public static function isContributor(\structure\Structure $eStructure): bool {

		// Deux conditions, et la première n'est pas redondante : des prix peuvent
		// exister sans avoir jamais été transmis — proposés d'après les produits, ou
		// hérités d'un import — et `hasQuotation` marque le geste, pas la donnée. Sans
		// lui, une ferme qui n'a rien validé accédait aux fourchettes des autres.
		if($eStructure->conf(\structure\Feature::class)['hasQuotation'] !== TRUE) {
			return FALSE;
		}

		$from = \Clock::now()->modify('-'.QuotationSetting::VALIDITY_MONTHS.' month')->format('Y-m-d H:i:s');

		return Suggestion::model()
			->whereStructure($eStructure)
			->whereUpdatedAt('>=', $from)
			->count() > 0;

	}

	/**
	 * La première ferme du compte en ligne dont les relevés montrent déjà les prix des autres : il les gère, ils lui
	 * sont ouverts et elle a donné les siens. Une ferme dont il n'est que membre ne compte pas, ses relevés le
	 * refuseraient. `hasQuotation` se lit avant `acceptQuotation()`, qui charge les productions. Un visiteur ne coûte
	 * aucune requête.
	 */
	public static function getContributorStructure(): \structure\Structure {

		if(\user\ConnectionLib::getOnline()->empty()) {
			return new \structure\Structure();
		}

		$ccStructureUser = \structure\StructureLib::getOnline();

		if($ccStructureUser->offsetExists(\structure\Structure::PRODUCER)) {

			foreach($ccStructureUser[\structure\Structure::PRODUCER] as $eStructure) {

				if(
					$eStructure->canManage() and
					$eStructure->conf(\structure\Feature::class)['hasQuotation'] === TRUE and
					$eStructure->acceptQuotation() and
					self::isContributor($eStructure)
				) {
					return $eStructure;
				}

			}

		}

		return new \structure\Structure();

	}

	/**
	 * Les confirmations d'une structure, de la plus récente à la plus ancienne.
	 */
	public static function getHistory(\structure\Structure $eStructure, int $limit = 24): \Collection {

		return Submission::model()
			->select(['quotations', 'prices', 'confirmedAt'])
			->whereStructure($eStructure)
			->sort(['confirmedAt' => SORT_DESC])
			->getCollection(0, $limit);

	}

}
?>
