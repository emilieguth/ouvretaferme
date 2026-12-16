<?php
namespace asset;

/**
 * Les révisions d'un plan d'amortissement.
 *
 * Une révision découpe le plan en segments : jusqu'à sa date le plan reste ce qu'il était, à partir
 * d'elle il repart de la base restant à amortir, étalée sur la durée qui reste. C'est la règle du
 * PCG, prospective — un exercice clos n'est jamais retouché.
 *
 * Quatre causes ouvrent un segment, et le moteur n'a pas à les distinguer : seules comptent la date
 * et la base. Le type sert à dire sur la fiche ce qui s'est passé.
 */
class RevisionLib extends \asset\RevisionCrud {

	/**
	 * Seul ce qui vient de l'extérieur. La date porte au premier jour de l'exercice courant, la base
	 * est la base restant à amortir à cette date, la durée d'origine se lit sur la fiche ou sur la
	 * révision qu'on remplace : le serveur les calcule, et les accepter ici les rendrait saisissables
	 * par l'API, qui lit cette liste telle quelle (framework/core/Api.php).
	 *
	 * Pas de getPropertiesUpdate : une révision ne se modifie pas, elle se remplace. Une nouvelle
	 * saisie sur le même exercice supprime la précédente et en crée une neuve, faute de quoi
	 * l'historique porterait deux lignes contradictoires à la même date.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['durationNew', 'reason'];
	}

	/**
	 * La base restant à amortir à l'ouverture de l'exercice courant : la base amortissable, valeur
	 * résiduelle exclue, moins ce que le plan a doté avant, sans le 29 (`getSegmentBaseAt()`). Elle ne
	 * se saisit pas — la laisser à la main serait le plus sûr moyen d'obtenir un plan incohérent avec la
	 * comptabilité.
	 */
	public static function getAmortizableBaseAt(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		// La base restante se lit sur le plan, pas sur les seules dotations enregistrées : le cumul du
		// plan porte aussi la reprise d'antériorité (economicAmortization) et les annuités théoriques
		// des exercices pas encore clôturés. Ne compter que les dotations écrites surévaluait la base
		// d'une fiche reprise de tout son cumul repris. Une révision déjà posée sur l'exercice visé ne
		// fausse rien : son segment commence à cet exercice, les périodes antérieures n'en dépendent pas.
		$amortizedBefore = ($eAsset['resumeDate'] !== NULL) ? (float)$eAsset['economicAmortization'] : 0.0;

		foreach(AmortizationLib::computeTable($eAsset) as $period) {

			if($period['financialYear']['endDate'] >= $eFinancialYear['startDate']) {
				break;
			}

			// Le cumul du plan inclut déjà la reprise : le lire sur la dernière période évite de la
			// compter deux fois.
			$amortizedBefore = (float)$period['amortizationValueCumulated'];

		}

		return round(AssetLib::getAmortizableBase($eAsset, 'economic') - $amortizedBefore, 2);

	}

	/**
	 * La base du segment qu'un changement de durée ouvrirait à l'ouverture de l'exercice : la base
	 * restant à amortir moins la part déductible des dépréciations, bornée à zéro comme celle d'une
	 * dépréciation (`DepreciationLib::create()`), qui n'abaisse la base que de cette part.
	 *
	 * Le cumul du plan ne porte que les amortissements. Une dépréciation constatée sur un exercice
	 * antérieur a déjà abaissé la base de son propre segment, et un changement de durée posé sur un
	 * exercice suivant ouvre un segment neuf : sans le 29, il repartirait de la base d'avant la perte
	 * de valeur, et le plan amortirait la dépréciation une seconde fois.
	 */
	public static function getSegmentBaseAt(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		return max(0.0, round(self::getAmortizableBaseAt($eAsset, $eFinancialYear) - DepreciationLib::getBaseReduction($eAsset, $eFinancialYear['startDate']), 2));

	}

	/**
	 * La valeur nette comptable à l'ouverture de l'exercice, valeur résiduelle et dépréciations
	 * comprises, sur la règle de `AssetLib::getNetValue()`.
	 */
	public static function getNetValueAt(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		// Le transfert au 28 passe d'un compte à l'autre sans changer la valeur nette : seules les dépréciations et la
		// reprise annuelle de leur part non déductible la font bouger.
		$nonDeductible = DepreciationLib::sumBefore($eAsset, $eFinancialYear['startDate'])['nonDeductible'];
		$released = DepreciationLib::sumPlanMovements($eAsset, date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day')))['release'];

		return AssetLib::getNetValueFrom(
			$eAsset,
			round(AssetLib::getAmortizableBase($eAsset, 'economic') - self::getAmortizableBaseAt($eAsset, $eFinancialYear), 2),
			round(DepreciationLib::getBaseReduction($eAsset, $eFinancialYear['startDate']) + $nonDeductible - $released, 2)
		);

	}

	/**
	 * La révision déjà posée sur un exercice, s'il y en a une. Un exercice n'en porte qu'une : une
	 * seconde saisie corrige la première au lieu de s'empiler. Sans ça l'historique afficherait deux
	 * lignes contradictoires à la même date, dont la première n'a jamais produit d'effet.
	 *
	 * Une dépréciation ne remplace que la révision d'une dépréciation. Celle qui ouvre le plan de la part
	 * conservée d'une cession partielle (`DepreciationLib::copyToKeptAsset()`) ne pointe vers aucune :
	 * elle n'est pas une saisie à corriger, et l'effacer ferait repartir le plan de l'exercice de la
	 * scission sur une base que la dépréciation recopiée n'abaisse plus.
	 */
	public static function getByFinancialYearForAsset(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $type = Revision::DURATION): Revision {

		return Revision::model()
			->select(Revision::getSelection())
			->whereAsset($eAsset)
			->whereFinancialYear($eFinancialYear)
			->whereType($type)
			->whereDepreciation('!=', NULL, if: $type === Revision::DEPRECIATION)
			->get();

	}

	/**
	 * Enregistre un changement de durée, et porte la nouvelle durée sur la fiche.
	 *
	 * Trois règles, toutes ici parce qu'elles vont ensemble et qu'aucun appelant ne doit pouvoir en
	 * oublier une :
	 *
	 * - un exercice ne garde qu'un changement : une seconde saisie remplace la première, sinon
	 *   l'historique porterait deux lignes contradictoires à la même date ;
	 * - revenir à la durée d'origine efface le changement au lieu d'en poser un qui ne change rien,
	 *   faute de quoi le plan afficherait une valeur nette étalée sur la durée résiduelle — les mêmes
	 *   montants, une fiche illisible ;
	 * - la fiche porte la durée courante, la révision garde la trace de l'ancienne. Les deux écritures
	 *   sont indissociables : sans la seconde, le plan repartirait sur l'ancienne durée.
	 *
	 * L'élément reste sans id quand le changement s'annule : c'est ainsi que l'appelant sait quel
	 * message afficher.
	 */
	public static function create(Revision $e): void {

		$e->expects(['asset', 'financialYear', 'type']);

		Revision::model()->beginTransaction();

			$eRevisionExisting = self::getByFinancialYearForAsset($e['asset'], $e['financialYear'], $e['type']);

			if($eRevisionExisting->notEmpty()) {
				parent::delete($eRevisionExisting);
			}

			// Le retour à la durée d'origine n'efface le segment que pour un changement de durée : une
			// dépréciation porte la même durée avant et après, et s'effacerait à ce test.
			if($e['type'] !== Revision::DURATION or (int)$e['durationNew'] !== (int)$e['durationOld']) {
				parent::create($e);
			}

			if($e['type'] === Revision::DURATION) {

				$eAsset = $e['asset'];
				$eAsset['economicDuration'] = $e['durationNew'];
				$eAsset['fiscalDuration'] = $e['durationNew'];

				AssetLib::update($eAsset, ['economicDuration', 'fiscalDuration', 'endDate', 'isExcess']);

			}

		Revision::model()->commit();

	}

	public static function getByAsset(Asset $eAsset): \Collection {

		if($eAsset->exists() === FALSE) {
			return new \Collection();
		}

		return Revision::model()
			->select(Revision::getSelection())
			->whereAsset($eAsset)
			->sort(['date' => SORT_ASC])
			->getCollection();

	}

	public static function getByDepreciation(Depreciation $eDepreciation): \Collection {

		$eDepreciation->expects(['id', 'asset']);

		return Revision::model()
			->select(Revision::getSelection())
			->whereAsset($eDepreciation['asset'])
			->whereDepreciation($eDepreciation)
			->getCollection();

	}

	public static function deleteByAsset(Asset $eAsset): void {

		if($eAsset->exists() === FALSE) {
			return;
		}

		foreach(self::getByAsset($eAsset) as $eRevision) {
			self::delete($eRevision);
		}

	}

	/**
	 * La révision qui s'applique à un exercice : celle dont la date y tombe. Une seule par exercice,
	 * la plus tardive si plusieurs — les précédentes ont déjà produit leur effet sur le même exercice
	 * et la dernière décision fait foi.
	 */
	public static function getByFinancialYear(\Collection $cRevision, \financialYear\FinancialYear $eFinancialYear): \Collection {

		if($cRevision->empty()) {
			return new \Collection();
		}

		$cRevisionFound = new \Collection();

		foreach($cRevision as $eRevision) {

			if($eRevision['date'] < $eFinancialYear['startDate'] or $eRevision['date'] > $eFinancialYear['endDate']) {
				continue;
			}

			$cRevisionFound[] = $eRevision;

		}

		return $cRevisionFound;

	}

	/**
	 * Celle qui fixe la base du segment. Une dépréciation prime : sa base est la base restant à
	 * amortir diminuée de la perte, quand celle d'un changement de durée décidé le même jour ne la
	 * connaît pas. Retenir la seconde annulerait la dépréciation.
	 */
	public static function getForBase(\Collection $cRevision): Revision {

		if($cRevision->empty()) {
			return new Revision();
		}

		// On renvoie la dépréciation, à défaut la première révision trouvée
		return $cRevision->find(
			fn($e) => $e['type'] === Revision::DEPRECIATION,
			limit: 1,
			default: fn() => $cRevision->first()
		);

	}

	/**
	 * Celle qui fixe la durée du segment. Un changement de durée prime : les autres types portent la
	 * durée en vigueur au moment où ils ont été saisis, qui peut être antérieure à celle-ci.
	 */
	public static function getForDuration(\Collection $cRevision): Revision {

		if($cRevision->empty()) {
			return new Revision();
		}

		return $cRevision->find(
			fn($e) => $e['type'] === Revision::DURATION,
			limit: 1,
			default: fn() => $cRevision->first()
		);

	}

	/**
	 * Les mois qu'il reste à courir sur un segment ouvert à cette date : la durée retenue, moins ce
	 * qui a déjà couru depuis la mise en service. Jamais moins d'un mois — une durée révisée sous le
	 * temps déjà écoulé solde le bien sur l'exercice de la décision plutôt que de rendre un taux
	 * négatif.
	 */
	public static function getMonthsRemaining(Asset $eAsset, Revision $eRevision, \Collection $cRevision = new \Collection()): int {

		$duration = $eRevision['durationNew'] ?? self::getDurationAt($eAsset, $cRevision, $eRevision['date']);

		// La révision d'une cession partielle est datée du jour de la cession, qui tombe souvent en cours
		// de mois. Le mois entamé compte alors pour entier : tronqué, il ferait courir le plan de la part
		// conservée un mois au-delà de la durée du bien, et la période de solde le prolongerait d'un
		// exercice. Compté entier, le plan finit au plus tard avec le bien, la période de solde absorbant
		// l'écart. Les autres révisions ouvrent un exercice et gardent le compte qui a servi à leurs
		// exercices déjà dotés.
		$monthsElapsed = $eRevision->isPartialDisposal()
			? AmortizationLib::getMonthsStartedBetweenTwoDates($eAsset['startDate'], $eRevision['date'])
			: AmortizationLib::getMonthsBetweenTwoDates($eAsset['startDate'], $eRevision['date']);

		return max(1, $duration - $monthsElapsed);

	}

	/**
	 * La durée d'amortissement en vigueur à une date : celle du dernier changement de durée qui la
	 * précède, sinon la durée d'origine.
	 *
	 * Une dépréciation ne change pas la durée, elle l'emprunte. Figer celle du jour de sa saisie la
	 * rendrait fausse dès qu'un changement de durée arrive ensuite — mesuré : une dépréciation saisie
	 * sur une fiche de 36 mois gardait 36 après un passage à 48, et son segment repartait sur une
	 * durée que la fiche ne portait plus.
	 */
	public static function getDurationAt(Asset $eAsset, \Collection $cRevision, string $date): int {

		$eRevisionApplicable = new Revision();

		foreach($cRevision as $eRevision) {

			if($eRevision['type'] !== Revision::DURATION or $eRevision['date'] > $date) {
				continue;
			}

			if($eRevisionApplicable->empty() or $eRevision['date'] >= $eRevisionApplicable['date']) {
				$eRevisionApplicable = $eRevision;
			}

		}

		if($eRevisionApplicable->notEmpty()) {
			return (int)$eRevisionApplicable['durationNew'];
		}

		// Aucun changement de durée avant cette date : la durée d'origine, qui n'est celle de la fiche
		// que si aucun changement n'a eu lieu depuis.
		$eRevisionFirst = $cRevision->find(fn($e) => $e['durationOld'] !== NULL, limit: 1, default: new Revision());

		return (int)($eRevisionFirst['durationOld'] ?? $eAsset['economicDuration']);

	}

}
?>
