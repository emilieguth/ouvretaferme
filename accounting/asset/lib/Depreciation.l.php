<?php
namespace asset;

class DepreciationLib extends \asset\DepreciationCrud {

	/**
	 * Les dépréciations d'un exercice, indexées par immobilisation.
	 *
	 * getByFinancialYearForAsset() était interrogée une fois par fiche depuis write(), qui tourne
	 * pour chaque immobilisation lors de la simulation de clôture : 102 requêtes identiques à une
	 * ligne près sur l'écran de clôture d'une structure, sur 468 au total.
	 *
	 * Indexé par structure ET par exercice : la donnée dépend du tenant connecté, et un script qui
	 * boucle sur le parc (StructureLib::runAccountingAll()) rendrait sinon les dépréciations de la
	 * structure précédente.
	 *
	 * ⚠️ Cette lecture décide d'une écriture : create() s'en sert pour trouver la dépréciation à
	 * remplacer avant d'insérer la nouvelle. Toute écriture dans la table doit donc purger l'entrée,
	 * sans quoi deux create() successifs sur le même couple laisseraient un doublon en base, sans
	 * la moindre erreur.
	 */
	private static array $cDepreciationByFinancialYear = [];

	private static function getCacheKey(\financialYear\FinancialYear $eFinancialYear): string {
		return \structure\Structure::getConnected()['id'].'-'.$eFinancialYear['id'];
	}

	private static function clearCacheByAsset(Asset $eAsset): void {

		// L'immobilisation ne dit pas de quel exercice relève la dépréciation touchée : on purge tout
		// plutôt que de deviner. Le cache se remplit d'une requête, il ne coûte rien à perdre.
		self::$cDepreciationByFinancialYear = [];

	}

	public static function getPropertiesCreate(?string $origin = NULL): array {

		return match($origin) {
			// Une reprise ne rechoisit pas la nature : elle hérite de celle qu'elle reprend, posée par
			// la page. La laisser ici la rendrait construite depuis le POST, donc absente et refusée.
			'recovery' => ['amount', 'reason'],
			// Au micro, le forfait tient lieu de résultat fiscal, que la dépréciation ne réduit pas : la part non
			// déductible n'y a pas de sens, et reste à zéro (`create()`).
			'micro' => ['amount', 'type', 'reason'],
			default => ['amount', 'type', 'nonDeductible', 'reason'],
		};

	}

	/**
	 * Le solde du compte 29 à la clôture de l'exercice, avant son mouvement : ce qui a été déprécié lors des
	 * exercices ANTÉRIEURS, moins ce qui en a déjà été repris, moins les transferts au 28 et les reprises
	 * annuelles de la part non déductible jusqu'à cette clôture comprise (`AmortizationLib::fillDepreciationMovements()`).
	 *
	 * Le mouvement de l'exercice est exclu à dessein : les deux écrans qui s'en servent proposent justement
	 * de l'enregistrer, et le montant qu'ils affichent est celui d'avant lui. Le transfert de l'exercice
	 * s'écrit à la même clôture : une reprise saisie ne le reprend pas une seconde fois.
	 */
	public static function getBalance(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		$movements = self::sumBefore($eAsset, $eFinancialYear['endDate']);
		$plan = self::sumPlanMovements($eAsset, $eFinancialYear['endDate']);

		return round($movements['deductible'] + $movements['nonDeductible'] - $plan['transfer'] - $plan['release'], 2);

	}

	/**
	 * Les mouvements de dépréciation d'une fiche datés avant un jour, en deux parts : la déductible, qui abaisse la base
	 * du plan, et la non déductible, qui la laisse (`create()`). Une reprise retranche les siennes.
	 *
	 * Lu sur cDepreciation, porté par la sélection de la fiche : un mouvement daté de la clôture de son exercice
	 * (`create()`) ne compte qu'à partir du lendemain.
	 */
	public static function sumBefore(Asset $eAsset, string $date): array {

		$eAsset->expects(['cDepreciation']);

		$deductible = 0.0;
		$nonDeductible = 0.0;

		foreach($eAsset['cDepreciation'] as $eDepreciation) {

			if($eDepreciation['date'] >= $date) {
				continue;
			}

			$sign = match($eDepreciation['way']) {
				Depreciation::DOTATION => 1,
				Depreciation::RECOVERY => -1,
			};

			$deductible += $sign * ((float)$eDepreciation['amount'] - (float)$eDepreciation['nonDeductible']);
			$nonDeductible += $sign * (float)$eDepreciation['nonDeductible'];

		}

		return [
			'deductible' => round($deductible, 2),
			'nonDeductible' => round($nonDeductible, 2),
		];

	}

	/**
	 * Les transferts du 29 au 28 et les reprises annuelles de la part non déductible du plan de la fiche, sur les
	 * périodes closes au plus tard le jour donné, ce qu'une clôture a écrit compris (`AmortizationLib::computeTable()`).
	 * Une fiche sans plan n'en a pas.
	 */
	public static function sumPlanMovements(Asset $eAsset, string $until): array {

		$sum = ['transfer' => 0.0, 'release' => 0.0];

		$eAsset->expects(['cDepreciation']);

		if($eAsset['cDepreciation']->empty() or \asset\AmortizationLib::isAmortizable($eAsset) === FALSE) {
			return $sum;
		}

		$eAsset->expects(['cAmortization']);

		// Ce qui a été transféré ou repris avant la reprise de la fiche dans l'outil, une part conservée par exemple
		if($eAsset['resumeDate'] !== NULL and $eAsset['resumeDate'] <= $until) {
			$sum = \asset\AmortizationLib::getDepreciationMovementsBeforeResume($eAsset);
		}

		foreach(\asset\AmortizationLib::computeTable($eAsset) as $period) {

			if($period['financialYear']['endDate'] > $until and ($eAsset['endedDate'] === NULL or $eAsset['endedDate'] > $until)) {
				continue;
			}

			$sum['transfer'] += $period['depreciationTransfer'];
			$sum['release'] += $period['depreciationRelease'];

		}

		return [
			'transfer' => round($sum['transfer'], 2),
			'release' => round($sum['release'], 2),
		];

	}

	/**
	 * La nature de la part non déductible qui reste au 29 : sa reprise annuelle va au 7816, ou au 7876 quand elle a été
	 * dotée en 6876 (`getRecoveryClass()`). Une fiche qui porte les deux natures reprend d'abord l'exceptionnelle, comme
	 * une reprise saisie (`getTypeToRecover()`).
	 */
	public static function getReleaseType(Asset $eAsset, string $date): string {

		$eAsset->expects(['cDepreciation']);

		$balance = fn(string $type) => round(
			$eAsset['cDepreciation']->find(fn($e) => $e['type'] === $type and $e['way'] === Depreciation::DOTATION and $e['date'] < $date)->sum('nonDeductible')
			- $eAsset['cDepreciation']->find(fn($e) => $e['type'] === $type and $e['way'] === Depreciation::RECOVERY and $e['date'] < $date)->sum('nonDeductible'),
			2
		);

		return ($balance(Depreciation::EXCEPTIONAL) > 0) ? Depreciation::EXCEPTIONAL : Depreciation::NORMAL;

	}

	/**
	 * La base restant à amortir qu'aurait le bien s'il n'avait JAMAIS été déprécié : le plan rejoué
	 * sans les segments qu'ouvrent les dépréciations.
	 *
	 * Le transfert annuel du 29 au 28 en est tiré (avis CNC 2006-12 « Suivi des dépréciations », sous
	 * PCG, art. 214-18) : chaque année, l'écart entre ce plan et le plan déprécié passe du 29 au 28, et le
	 * solde du 29 qui reste borne toute reprise (`getRecoverableAmount()`).
	 */
	public static function getTheoreticalAmortizableBaseAtClosing(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		$eAssetTheoretical = clone $eAsset;
		$eAssetTheoretical['cRevision'] = $eAsset['cRevision']->find(fn($e) => $e['type'] !== Revision::DEPRECIATION);

		return RevisionLib::getAmortizableBaseAt(
			$eAssetTheoretical,
			new \financialYear\FinancialYear(['startDate' => self::getEffectDate($eFinancialYear)])
		);

	}

	/**
	 * La nature de ce qui reste à reprendre. Une dépréciation exceptionnelle se reprend au 7876, une
	 * normale au 7816 : la reprise hérite donc de la nature de la dotation, elle ne la rechoisit pas.
	 *
	 * Les deux natures peuvent coexister sur une même fiche, sur des exercices différents. On reprend
	 * alors l'exceptionnelle en premier : c'est celle qui répond à un événement ponctuel, donc la
	 * première à s'éteindre quand la valeur remonte.
	 */
	public static function getTypeToRecover(Asset $eAsset): string {

		$eAsset->expects(['cDepreciation']);

		$cDepreciation = $eAsset['cDepreciation'];

		$balance = fn(string $type) => round(
			$cDepreciation->find(fn($e) => $e['type'] === $type and $e['way'] === Depreciation::DOTATION)->sum('amount')
			- $cDepreciation->find(fn($e) => $e['type'] === $type and $e['way'] === Depreciation::RECOVERY)->sum('amount'),
			2
		);

		return ($balance(Depreciation::EXCEPTIONAL) > 0) ? Depreciation::EXCEPTIONAL : Depreciation::NORMAL;

	}

	/**
	 * Ce qu'il est possible de reprendre à la clôture de cet exercice : le solde du compte 29, transferts au 28
	 * de l'exercice compris (`getBalance()`). Le transfert annuel ramène ce solde, chaque année, à ce qui reste de
	 * la perte de valeur au regard du plan d'origine (avis CNC 2006-12, sous PCG, art. 214-18) : la reprise s'y borne,
	 * et ramène la valeur nette comptable au plus à celle qu'aurait eue le bien sans dépréciation.
	 */
	public static function getRecoverableAmount(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		return max(0.0, self::getBalance($eAsset, $eFinancialYear));

	}

	/**
	 * La part non déductible des dépréciations que la liasse d'un exercice réintègre, et celle de leurs reprises qu'elle
	 * déduit : le produit d'une provision non déduite n'est pas imposable (BOI-BIC-PROV-40-10-10 § 430). Les reprises
	 * sont la reprise annuelle du plan (`AmortizationLib::fillDepreciationMovements()`), la part non déductible d'une
	 * reprise saisie (`create()`) et celle que la sortie reprend avec le reste du 29.
	 *
	 * Les mouvements qu'une part conservée reçoit de son bien d'origine (`copyToKeptAsset()`) sont datés avant sa
	 * reprise et ne comptent pas : le bien d'origine les a déjà déclarés. Une cession partielle ne reprend à la sortie
	 * que la part cédée, le reste suivant la part conservée.
	 *
	 * @return array{dotation: float, recovery: float}
	 */
	public static function getNonDeductibleMovements(\financialYear\FinancialYear $eFinancialYear): array {

		$dotation = 0.0;
		$recovery = 0.0;

		$before = date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day'));

		foreach(AssetLib::getAssetsByFinancialYear($eFinancialYear) as $eAsset) {

			if($eAsset['cDepreciation']->empty()) {
				continue;
			}

			// Le bien entier d'une cession partielle, dont la projection du registre a réduit les montants à la part cédée
			$eAssetWhole = $eAsset['disposedWhole'] ?? $eAsset;
			$keptFrom = ($eAsset['splitFrom']->notEmpty() and $eAsset['resumeDate'] !== NULL) ? $eAsset['resumeDate'] : NULL;

			foreach($eAsset['cDepreciation'] as $eDepreciation) {

				if(
					$eDepreciation['date'] < $eFinancialYear['startDate'] or
					$eDepreciation['date'] > $eFinancialYear['endDate'] or
					($keptFrom !== NULL and $eDepreciation['date'] < $keptFrom)
				) {
					continue;
				}

				match($eDepreciation['way']) {
					Depreciation::DOTATION => $dotation += (float)$eDepreciation['nonDeductible'],
					Depreciation::RECOVERY => $recovery += (float)$eDepreciation['nonDeductible'],
				};

			}

			$released = self::sumPlanMovements($eAssetWhole, $eFinancialYear['endDate'])['release'] - self::sumPlanMovements($eAssetWhole, $before)['release'];

			if($keptFrom !== NULL and $keptFrom >= $eFinancialYear['startDate'] and $keptFrom <= $eFinancialYear['endDate']) {
				$released -= AmortizationLib::getDepreciationMovementsBeforeResume($eAsset)['release'];
			}

			$recovery += $released;

			if($eAsset['endedDate'] !== NULL and $eAsset['endedDate'] >= $eFinancialYear['startDate'] and $eAsset['endedDate'] <= $eFinancialYear['endDate']) {

				$remaining = self::sumBefore($eAssetWhole, $eAsset['endedDate'])['nonDeductible'] - self::sumPlanMovements($eAssetWhole, $eAsset['endedDate'])['release'];

				$recovery += max(0.0, $remaining) * ($eAsset['disposedShare'] ?? 1.0);

			}

		}

		return [
			'dotation' => round($dotation, 2),
			'recovery' => round($recovery, 2),
		];

	}

	/**
	 * Ce qu'une dépréciation de l'exercice peut déduire au plus : la valeur nette fiscale à la clôture, après
	 * dérogatoire (BOI-BIC-PROV-40-10-10 § 60), moins la part déductible des dépréciations antérieures que le 29 porte
	 * encore, déjà déduite. Au-delà, la dépréciation n'est pas déductible ; l'écran le dit et ne refuse rien, la part
	 * non déductible restant une décision de la structure.
	 *
	 * La valeur nette fiscale est celle du registre (`AmortizationLib::getRegisterRow()`), transferts au 28 compris.
	 * Un bien sans plan la garde à sa valeur entière.
	 */
	public static function getDeductibleCeilingAtClosing(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		$fiscalNetValue = AmortizationLib::isAmortizable($eAsset)
			? (float)AmortizationLib::getRegisterRow($eAsset, $eFinancialYear)['fiscalNetValue']
			: (float)$eAsset['value'];

		$deducted = round(
			self::sumBefore($eAsset, $eFinancialYear['endDate'])['deductible'] - self::sumPlanMovements($eAsset, $eFinancialYear['endDate'])['transfer'],
			2
		);

		return round($fiscalNetValue - $deducted, 2);

	}

	/**
	 * La valeur nette comptable à la clôture de l'exercice, dotation de l'année comprise et valeur
	 * résiduelle comprise : c'est elle que la dépréciation vient réduire (PCG art. 214-5 et 214-6),
	 * et le plafond de ce qu'on peut déprécier. Un bien amortissable dont seule la résiduelle reste
	 * au bilan se déprécie donc encore de cette résiduelle.
	 */
	public static function getNetValueAtClosing(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		return round(self::getAmortizableBaseAtClosing($eAsset, $eFinancialYear) + (float)$eAsset['residualValue'], 2);

	}

	/**
	 * La base restant à amortir à la clôture de l'exercice, dotation de l'année comprise : la valeur
	 * nette comptable moins la valeur résiduelle. Négative quand les dépréciations ont entamé la
	 * résiduelle.
	 *
	 * On la lit au premier jour de l'exercice suivant plutôt qu'au dernier de celui-ci : la valeur
	 * nette de clôture est la valeur d'ouverture du suivant, et getAmortizableBaseAt raisonne en
	 * dates d'ouverture. L'exercice suivant n'existe pas forcément encore en base, d'où l'élément
	 * construit à la volée — seul son startDate est lu.
	 */
	public static function getAmortizableBaseAtClosing(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		// Le cumul du plan ne porte que les amortissements : les dépréciations déjà constatées vivent
		// au 29 et se retranchent à part, sans quoi la valeur nette serait surestimée de leur solde et
		// l'on pourrait déprécier deux fois la même valeur sur deux exercices. Le transfert au 28 passe
		// d'un compte à l'autre sans changer la valeur nette ; la reprise annuelle de la part non
		// déductible la relève.
		$movements = self::sumBefore($eAsset, $eFinancialYear['endDate']);

		return round(
			self::getSegmentBaseAtClosing($eAsset, $eFinancialYear)
			- $movements['nonDeductible'] + self::sumPlanMovements($eAsset, $eFinancialYear['endDate'])['release'],
			2
		);

	}

	/**
	 * La base restant à amortir du plan à la clôture de l'exercice, avant son mouvement : le plan, moins la part
	 * déductible des dépréciations des exercices antérieurs. La part non déductible ne l'abaisse pas (note CNC
	 * sous PCG 214-14), sa reprise annuelle suit l'amortissement de la partie dépréciée.
	 */
	public static function getSegmentBaseAtClosing(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		return round(
			RevisionLib::getAmortizableBaseAt(
				$eAsset,
				new \financialYear\FinancialYear(['startDate' => self::getEffectDate($eFinancialYear)])
			) - self::getBaseReduction($eAsset, $eFinancialYear['endDate']),
			2
		);

	}

	/**
	 * Ce dont les dépréciations datées avant un jour abaissent la base du plan : leur part déductible, moins ce qu'une
	 * part conservée a reçu déjà transféré au 28 (`copyToKeptAsset()`), que son cumul repris porte et que le plan
	 * compte donc déjà.
	 */
	public static function getBaseReduction(Asset $eAsset, string $date): float {

		$transferred = ($eAsset['resumeDate'] !== NULL and $eAsset['resumeDate'] <= $date)
			? \asset\AmortizationLib::getDepreciationMovementsBeforeResume($eAsset)['transfer']
			: 0.0;

		return round(self::sumBefore($eAsset, $date)['deductible'] - $transferred, 2);

	}

	/**
	 * La date d'effet : le premier jour de l'exercice suivant. Une dépréciation se constate à
	 * l'inventaire, mais le plan révisé ne s'applique qu'à partir de l'exercice d'après — l'exercice
	 * en cours garde la dotation que son plan prévoyait.
	 */
	public static function getEffectDate(\financialYear\FinancialYear $eFinancialYear): string {
		return date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 day'));
	}

	/**
	 * Enregistre une dépréciation, et le segment de plan qu'elle ouvre.
	 *
	 * Les deux écritures sont indissociables : la dépréciation est l'objet comptable, qui portera la
	 * dotation au 6816 et le crédit au 29x ; la révision est ce qui fait repartir le plan de la valeur
	 * nette comptable diminuée de la dépréciation et de la valeur résiduelle. Sans la seconde, le bien
	 * continuerait de s'amortir comme si de rien n'était, et la dépréciation ne serait qu'une écriture
	 * sans effet.
	 *
	 * Un exercice ne porte qu'une dépréciation par fiche : une seconde saisie corrige la première.
	 * Sans ça la fiche accumulerait des dotations que rien ne distingue d'un empilement voulu.
	 *
	 * La base restant à amortir est bornée à zéro. Une dotation qui la dépasse entame la résiduelle,
	 * que le plan n'amortit pas et qui ne se révise pas d'office : la part au-delà réduit la valeur
	 * nette au bilan par le 29, sans rien laisser à amortir, et une reprise qui ne la rend pas toute
	 * laisse la base à zéro. Décision du 2026-12-04,
	 * pas un texte : PCG art. 214-4, 214-14 et 214-17 ne tranchent pas.
	 */
	public static function create(Depreciation $e): void {

		$e->expects(['asset', 'financialYear', 'amount', 'type', 'way']);

		$eAsset = $e['asset'];
		$eFinancialYear = $e['financialYear'];

		Depreciation::model()->beginTransaction();

			$eDepreciationExisting = self::getByFinancialYearForAsset($eAsset, $eFinancialYear);

			if($eDepreciationExisting->notEmpty()) {
				parent::delete($eDepreciationExisting);
			}

			self::clearCacheByAsset($eAsset);

			$e['date'] = $eFinancialYear['endDate'];

			// La part non déductible d'une reprise ne se saisit pas : elle est celle du solde du 29 qu'elle
			// reprend, au prorata. Aucun texte ne fixe l'ordre dans lequel une reprise consomme les deux parts
			// (BOI-BIC-PROV-40-10-10 § 430 ne borne que ce qui est imposable) ; le prorata ne présume rien de la
			// cause de la reprise, et sa part non déductible se déduit à la liasse.
			if($e['way'] === Depreciation::RECOVERY) {
				$e['nonDeductible'] = self::getRecoveryNonDeductible($eAsset, $eFinancialYear, (float)$e['amount']);
			}

			$e['nonDeductible'] ??= 0.0;

			parent::create($e);

			// Une fiche sans plan n'a pas de segment à ouvrir : la révision compagne n'y segmenterait
			// rien et figurerait quand même dans l'historique, où elle annoncerait une révision de plan
			// sur une fiche qui n'en a pas. Sa valeur au bilan se lit alors directement, valeur brute
			// moins le solde du 29.
			if(\asset\AmortizationLib::isAmortizable($eAsset)) {

				// La base du segment se calcule APRÈS l'enregistrement : getSegmentBaseAtClosing lit le
				// plan, et le plan doit déjà ignorer l'ancienne dépréciation qu'on vient de remplacer.
				$amortizableBase = self::getSegmentBaseAtClosing($eAsset, $eFinancialYear);
				$deductible = round((float)$e['amount'] - (float)$e['nonDeductible'], 2);

				$eRevisionExisting = RevisionLib::getByFinancialYearForAsset($eAsset, $eFinancialYear, Revision::DEPRECIATION);

				if($eRevisionExisting->notEmpty()) {
					RevisionLib::delete($eRevisionExisting);
				}

				$eRevision = new Revision([
					'asset' => $eAsset,
					'type' => Revision::DEPRECIATION,
					// La date d'effet ouvre l'exercice suivant, mais l'exercice de rattachement reste celui
					// où la décision a été prise : c'est le seul qui existe à coup sûr en base, et c'est lui
					// qu'on interroge pour retrouver la révision à remplacer.
					'date' => self::getEffectDate($eFinancialYear),
					'financialYear' => $eFinancialYear,
					'depreciation' => $e,
					// Une dotation abaisse la base du segment, une reprise la relève, de leur seule part
					// déductible : le montant est positif dans les deux cas, c'est le sens qui décide.
					// Bornée à zéro dans les deux sens (docblock).
					'amortizableBase' => max(0.0, round(match($e['way']) {
						Depreciation::DOTATION => $amortizableBase - $deductible,
						Depreciation::RECOVERY => $amortizableBase + $deductible,
					}, 2)),
					// Pas de durée : une dépréciation ne la change pas. La figer ici la rendrait fausse dès
					// qu'un changement de durée arrive ensuite — le moteur la résout à la date d'effet.
					'durationOld' => NULL,
					'durationNew' => NULL,
					'reason' => $e['reason'],
				]);

				RevisionLib::create($eRevision);

			}

			// Le transfert au 28 rapproche les deux plans (`AmortizationLib::fillDepreciationMovements()`) :
			// la dépréciation seule ne fait plus entrer la fiche dans le dérogatoire. Le recalcul reste,
			// pour la fiche dont le mouvement remplacé l'y avait fait entrer. Relue depuis la base parce
			// qu'AssetLib::update() recalcule des propriétés dérivées et a besoin de la fiche entière.
			AssetLib::update(AssetLib::getById($eAsset['id']), ['isExcess']);

		Depreciation::model()->commit();

	}

	/** La part non déductible d'une reprise saisie : celle du solde du 29 qu'elle reprend, au prorata (`create()`). */
	private static function getRecoveryNonDeductible(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, float $amount): float {

		$balance = self::getBalance($eAsset, $eFinancialYear);

		if($balance <= 0.0) {
			return 0.0;
		}

		$nonDeductible = self::sumBefore($eAsset, $eFinancialYear['endDate'])['nonDeductible'] - self::sumPlanMovements($eAsset, $eFinancialYear['endDate'])['release'];

		return round(min($amount, max(0.0, $nonDeductible) * $amount / $balance), 2);

	}

	/**
	 * La charge qui répond au 29 d'une dotation : le 6816, ou le 6876 en exceptionnel. Un titre ne s'use
	 * pas dans l'exploitation, sa perte de valeur est financière : sa dotation va au 6866, quelle que soit
	 * sa nature.
	 */
	public static function getChargeClass(Asset $eAsset, string $type): string {

		if($eAsset->isFinancial()) {
			return \account\AccountSetting::DOTATION_FINANCIAL_ON_ASSET_DEPRECIATION;
		}

		return match($type) {
			Depreciation::NORMAL => \account\AccountSetting::DOTATION_NORMAL_ON_ASSET_DEPRECIATION,
			Depreciation::EXCEPTIONAL => \account\AccountSetting::DOTATION_EXCEPTIONAL_ON_ASSET_DEPRECIATION,
		};

	}

	/**
	 * Le produit qui répond au 29 d'une reprise, annuelle ou de sortie : le 7816, ou le 7876 en
	 * exceptionnel, et le 7866 pour un titre. La nature de la reprise est héritée de la dotation qu'elle
	 * reprend, les deux comptes se répondent donc toujours. Une dotation d'un titre passée autrefois en
	 * 6816 se reprend en 7866 : le passé ne se reclasse pas, la reprise suit la nature du bien.
	 */
	public static function getRecoveryClass(Asset $eAsset, string $type): string {

		if($eAsset->isFinancial()) {
			return \account\AccountSetting::RECOVERY_FINANCIAL_ON_ASSET_DEPRECIATION;
		}

		return match($type) {
			Depreciation::NORMAL => \account\AccountSetting::RECOVERY_NORMAL_ON_ASSET_DEPRECIATION,
			Depreciation::EXCEPTIONAL => \account\AccountSetting::RECOVERY_EXCEPTIONAL_ON_ASSET_DEPRECIATION,
		};

	}

	/**
	 * Le 29x de la fiche. La classe dérivée gagne un chiffre (21540000 → 291540000) : sans rtrim + pad, le
	 * label fait neuf caractères et l'écriture est refusée.
	 */
	public static function getAccountLabel(Asset $eAsset): string {

		$eAsset->expects(['accountLabel']);

		return \account\AccountLabelLib::pad(
			rtrim(\account\AccountLabelLib::getDepreciationClassFromClass($eAsset['accountLabel']), '0')
		);

	}

	/**
	 * Écrit la dotation aux dépréciations de l'exercice : débit 6816 (6876 en exceptionnel, 6866 pour un
	 * titre), crédit 29x.
	 *
	 * Une seule écriture, et rien à l'ouverture de l'exercice suivant : le 29x est un compte de bilan,
	 * repris par les à-nouveaux comme tous les autres (OperationLib::getForOpening() reporte tout sauf
	 * les classes 6 et 7). Ce qui change l'an prochain, c'est le plan, pas une écriture de plus.
	 */
	public static function write(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, \journal\JournalCode $eJournalCode, bool $simulate): \Collection {

		$eAsset->expects(['cDepreciation']);

		// Le mouvement se lit sur la fiche telle que le registre la donne, et non en base : une fiche cédée
		// en partie sur l'exercice y arrive ramenée à sa part sortie (`AssetLib::projectPartialDisposal()`),
		// et la part conservée dote le reste sur la sienne (`copyToKeptAsset()`). Lu en base, le mouvement
		// entier se doterait sur la fiche d'origine en plus de la part conservée.
		$eDepreciation = $eAsset['cDepreciation']->find(
			fn($e) => $e['financialYear']->is($eFinancialYear),
			limit: 1,
			default: new Depreciation()
		);

		if($eDepreciation->empty() or (float)$eDepreciation['amount'] <= 0) {
			return new \Collection();
		}

		// Une clôture rejouée ne réécrit pas : un exercice peut être rouvert puis refermé, et la
		// dépréciation, elle, reste en base. Le garde d'amortizeAll() ne couvre que les dotations aux
		// amortissements, qui laissent une ligne dans assetAmortization ; une dépréciation n'en laisse
		// aucune, c'est donc le journal qui fait foi.
		if($simulate === FALSE and self::isBooked($eAsset, $eFinancialYear)) {
			return new \Collection();
		}

		$cOperation = new \Collection();

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);

		$counterpartClass = match($eDepreciation['way']) {
			Depreciation::DOTATION => self::getChargeClass($eAsset, $eDepreciation['type']),
			Depreciation::RECOVERY => self::getRecoveryClass($eAsset, $eDepreciation['type']),
		};

		// Le plan d'un exercice ne suit pas les ajouts du plan générique (`AccountLib::duplicateForFinancialYear()`) :
		// le 6866 et le 7866 y manquent souvent, et l'écriture réelle les y crée.
		if($simulate === FALSE and $eAsset->isFinancial()) {
			\account\AccountLib::getOrCreateFromGeneric($counterpartClass, $eFinancialYear);
		}

		$accountLabelDepreciation = self::getAccountLabel($eAsset);

		$eAccountDepreciation = \account\AccountLib::askByClass(mb_substr($accountLabelDepreciation, 0, 3));

		$description = new AssetUi()->getTranslation(match($eDepreciation['way']) {
			Depreciation::DOTATION => $eAsset->isFinancial() ? 'depreciation-financial' : 'depreciation-asset',
			Depreciation::RECOVERY => $eAsset->isFinancial() ? 'recovery-depreciation-financial' : 'recovery-depreciation-asset',
		}).' '.$eAsset['description'];

		$common = [
			'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
			'date' => $eFinancialYear['endDate'],
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => $description,
			'amount' => (float)$eDepreciation['amount'],
			'financialYear' => $eFinancialYear['id'],
			'hash' => $hash,
			'journalCode' => $eJournalCode['id'],
		];

		// Le sens du mouvement retourne l'écriture : une dotation crédite le 29 en débitant la charge,
		// une reprise le débite en créditant le produit.
		[$counterpartType, $depreciationType] = match($eDepreciation['way']) {
			Depreciation::DOTATION => [\journal\OperationElement::DEBIT, \journal\OperationElement::CREDIT],
			Depreciation::RECOVERY => [\journal\OperationElement::CREDIT, \journal\OperationElement::DEBIT],
		};

		$lines = [
			// La charge ou le produit
			$common + [
				'accountNumber' => $counterpartClass,
				'accountLabel' => \account\AccountLabelLib::pad($counterpartClass),
				'type' => $counterpartType,
			],
			// La dépréciation elle-même
			$common + [
				'accountNumber' => $eAccountDepreciation['class'],
				'accountLabel' => $accountLabelDepreciation,
				'type' => $depreciationType,
			],
		];

		foreach($lines as $values) {

			if($simulate) {
				$cOperation->append(new \journal\Operation($values));
			} else {
				$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
			}

		}

		return $cOperation;

	}

	/**
	 * La valeur nette comptable à la fin d'une période du plan, celle du registre (`AmortizationLib`) : la valeur
	 * entière, valeur résiduelle comprise, moins le cumul des amortissements de la période et le solde du 29 à sa
	 * clôture. La fin de segment du plan (`endValue`) ne la donne pas : elle ne compte ni la résiduelle, que le plan
	 * n'amortit pas, ni la dépréciation de l'exercice, dont le segment ne s'ouvre qu'à l'exercice suivant.
	 */
	public static function getNetValueAtPeriodEnd(Asset $eAsset, array $period): float {

		// Le transfert passe au 28 ce que le registre retranche du 29
		return AssetLib::getNetValueFrom(
			$eAsset,
			(float)$period['amortizationValueCumulated'] + self::sumPlanMovements($eAsset, $period['financialYear']['endDate'])['transfer'],
			self::getRegisterAmounts($eAsset, $period['financialYear'])['endFinancialYearValue']
		);

	}

	/**
	 * Les montants du registre pour un exercice : ce qui était déprécié avant, ce qui a été doté et
	 * repris pendant, et le solde à la fin. Le transfert au 28 et la reprise annuelle de la part non
	 * déductible sont des reprises du 29 : ils comptent avec elles, dans la colonne des reprises de
	 * l'exercice (2033-D ligne 634, 2139-E, 2149 4C et 4G).
	 *
	 * Se lit sur cDepreciation, porté par la sélection de la fiche : le registre boucle sur toutes les
	 * immobilisations, une requête par ligne y coûterait cher pour rien.
	 */
	public static function getRegisterAmounts(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		$before = 0.0;
		$dotation = 0.0;
		$recovery = 0.0;

		foreach($eAsset['cDepreciation'] as $eDepreciation) {

			$amount = (float)$eDepreciation['amount'];

			if($eDepreciation['date'] < $eFinancialYear['startDate']) {

				$before += match($eDepreciation['way']) {
					Depreciation::DOTATION => $amount,
					Depreciation::RECOVERY => -$amount,
				};

			} else if($eDepreciation['date'] <= $eFinancialYear['endDate']) {

				match($eDepreciation['way']) {
					Depreciation::DOTATION => $dotation += $amount,
					Depreciation::RECOVERY => $recovery += $amount,
				};

			}

		}

		$planBefore = self::sumPlanMovements($eAsset, date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day')));
		$planEnd = self::sumPlanMovements($eAsset, $eFinancialYear['endDate']);

		$before -= $planBefore['transfer'] + $planBefore['release'];
		$recovery += ($planEnd['transfer'] + $planEnd['release']) - ($planBefore['transfer'] + $planBefore['release']);

		return [
			'startFinancialYearValue' => round($before, 2),
			'currentFinancialYearDepreciation' => round($dotation, 2),
			'currentFinancialYearRecovery' => round($recovery, 2),
			'endFinancialYearValue' => round($before + $dotation - $recovery, 2),
		];

	}

	/**
	 * La clôture a-t-elle une dotation ou une reprise de dépréciation à écrire sur cet exercice ?
	 *
	 * Sert à ne signaler un 29x manuel que lorsqu'il ferait doublon : sans mouvement à écrire, une
	 * écriture manuelle n'est pas un doublon, seulement une dépréciation tenue hors des fiches.
	 */
	public static function hasSomethingToWrite(\financialYear\FinancialYear $eFinancialYear): bool {

		return Depreciation::model()
			->whereFinancialYear($eFinancialYear)
			->exists();

	}

	/**
	 * Une écriture de dépréciation est-elle déjà passée pour cette fiche, sur cet exercice ou, sans
	 * exercice, sur n'importe lequel ? Se lit sur le journal, seul endroit où la dotation laisse une trace.
	 */
	public static function isBooked(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): bool {

		return \journal\Operation::model()
			->join(\journal\OperationAsset::model(), 'm1.id = m2.operation AND m2.asset = '.(int)$eAsset['id'], 'INNER')
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_DEPRECIATION_CLASS.'%')
			->whereFinancialYear($eFinancialYear, if: $eFinancialYear->notEmpty())
			->exists();

	}

	/**
	 * La fiche porte-t-elle une dépréciation arrêtée ? Trois signes, aucun ne suffisant seul. Un mouvement
	 * posé sur un exercice clos l'a été à sa clôture, même quand le 29 est rattaché à une autre fiche :
	 * la part conservée d'une cession partielle reçoit le mouvement de la fiche d'origine sur son
	 * exercice (`copyToKeptAsset()`), et le journal ne connaît que la fiche d'origine. Une écriture
	 * rattachée à la fiche reste au journal d'un exercice rouvert, que la clôture suivante ne réécrit
	 * pas (`write()`), et celle de la fiche d'origine vaut pour la part conservée sur ce même exercice.
	 */
	public static function isClosedForAsset(Asset $eAsset): bool {

		if($eAsset->exists() === FALSE) {
			return FALSE;
		}

		$onClosedFinancialYear = Depreciation::model()
			->whereAsset($eAsset)
			->whereFinancialYear('IN', \financialYear\FinancialYear::model()
				->select('id')
				->whereStatus(\financialYear\FinancialYear::CLOSE)
				->getSql())
			->exists();

		return ($onClosedFinancialYear or self::isBooked($eAsset) or self::isBookedOnOrigin($eAsset));

	}

	/**
	 * La part conservée d'une cession partielle reçoit les mouvements de la fiche d'origine sur leurs exercices
	 * (`copyToKeptAsset()`), alors que le 29 de ces exercices reste rattaché à la fiche d'origine. Un exercice
	 * clos puis rouvert n'en garde que cette écriture : c'est elle qui dit le mouvement arrêté.
	 */
	private static function isBookedOnOrigin(Asset $eAsset): bool {

		$eAssetOrigin = Asset::model()
			->select('splitFrom')
			->whereId($eAsset['id'])
			->get()['splitFrom'];

		if($eAssetOrigin->empty()) {
			return FALSE;
		}

		$financialYears = \journal\Operation::model()
			->select('financialYear')
			->join(\journal\OperationAsset::model(), 'm1.id = m2.operation AND m2.asset = '.(int)$eAssetOrigin['id'], 'INNER')
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_DEPRECIATION_CLASS.'%')
			->getColumn('financialYear')
			->getIds();

		if($financialYears === []) {
			return FALSE;
		}

		return Depreciation::model()
			->whereAsset($eAsset)
			->whereFinancialYear('IN', $financialYears)
			->exists();

	}

	/**
	 * Les dépréciations déjà posées sur un exercice.
	 */
	public static function getByFinancialYearForAsset(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): Depreciation {

		$key = self::getCacheKey($eFinancialYear);

		self::$cDepreciationByFinancialYear[$key] ??= Depreciation::model()
			->select(Depreciation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->getCollection(NULL, NULL, 'asset');

		$cDepreciation = self::$cDepreciationByFinancialYear[$key];

		return $cDepreciation->offsetExists($eAsset['id']) ? $cDepreciation[$eAsset['id']] : new Depreciation();

	}

	public static function countByAsset(Asset $eAsset): int {

		if($eAsset->exists() === FALSE) {
			return 0;
		}

		return Depreciation::model()
			->whereAsset($eAsset)
			->count();

	}

	public static function getByAsset(Asset $eAsset): \Collection {

		return Depreciation::model()
			->select(Depreciation::getSelection())
			->whereAsset($eAsset)
			->getCollection();

	}

	/**
	 * La part d'un mouvement de dépréciation qui sort avec la part cédée d'un bien. La sortie la reprend
	 * (`AssetLib::dispose()`) et la part conservée garde le reste (`copyToKeptAsset()`) : prise des deux
	 * côtés sur le même mouvement, elle rend au centime le solde du bien entier.
	 */
	public static function getDisposedShare(Depreciation $eDepreciation, float $disposedRatio): float {

		return round((float)$eDepreciation['amount'] * $disposedRatio, 2);

	}

	/**
	 * La part conservée d'une cession partielle naît avec la dépréciation que la sortie n'a pas reprise :
	 * seule celle du bien cédé est soldée (PCG art. 1212-29), et les titres ou la part du bien que l'on garde
	 * n'ont pas retrouvé leur valeur du fait de la vente. Chaque mouvement se recopie sur son exercice,
	 * pour le reste de sa part : le registre de la part conservée en reprend le solde à l'ouverture, et
	 * une reprise ultérieure s'y borne.
	 *
	 * Une dépréciation abaisse la base du plan (PCG art. 214-17). La part conservée d'un bien amortissable
	 * reçoit donc une révision à la scission, qui fait repartir son plan de sa valeur nette
	 * dépréciée. Les révisions de la fiche d'origine ne se recopient pas : leur segment s'ouvre avant la
	 * reprise de la part conservée, dont le cumul repris couvre déjà ce qu'elles ont amorti. La révision
	 * ne pointe vers aucune dépréciation, la scission n'ayant constaté aucune perte.
	 */
	public static function copyToKeptAsset(Asset $eAssetDisposed, Asset $eAssetKept, float $disposedRatio): void {

		$eAssetKept->expects(['id', 'value', 'residualValue', 'economicMode', 'economicAmortization', 'resumeDate']);

		$balance = 0.0;
		$copied = 0;

		foreach(self::getByAsset($eAssetDisposed) as $eDepreciation) {

			$amount = round((float)$eDepreciation['amount'] - self::getDisposedShare($eDepreciation, $disposedRatio), 2);
			$nonDeductible = round((float)$eDepreciation['nonDeductible'] * (1 - $disposedRatio), 2);

			// Une part conservée que l'arrondi ramène à zéro ne se recopie pas : une dépréciation nulle est
			// refusée partout ailleurs, et ne dirait rien au registre.
			if($amount <= 0.0) {
				continue;
			}

			// parent::create() et non self::create() : celle-ci remplacerait le mouvement déjà recopié sur
			// le même exercice et poserait une révision par mouvement, quand la part conservée n'en reçoit
			// qu'une, à la scission.
			parent::create(new Depreciation([
				'asset' => $eAssetKept,
				'amount' => $amount,
				'way' => $eDepreciation['way'],
				'type' => $eDepreciation['type'],
				'date' => $eDepreciation['date'],
				'financialYear' => $eDepreciation['financialYear'],
				'reason' => $eDepreciation['reason'],
				'nonDeductible' => min($amount, $nonDeductible),
			]));

			// Seule la part déductible abaisse la base du plan (`create()`)
			$balance += match($eDepreciation['way']) {
				Depreciation::DOTATION => $amount - min($amount, $nonDeductible),
				Depreciation::RECOVERY => -($amount - min($amount, $nonDeductible)),
			};

			$copied++;

		}

		// Les transferts au 28 et les reprises annuelles du bien entier, période de sortie comprise, pour leur part
		// conservée : le cumul repris de la part conservée porte déjà ses transferts (`Asset::sumAmortizations()`), et
		// ces lignes, datées d'avant sa reprise, ne retranchent que son 29 (`sumPlanMovements()`).
		$transferred = 0.0;

		foreach(Amortization::model()
			->select(Amortization::getSelection())
			->whereAsset($eAssetDisposed)
			->whereType('IN', [Amortization::TRANSFER, Amortization::RELEASE])
			->getCollection() as $eAmortization) {

			$amount = round((float)$eAmortization['amount'] * (1 - $disposedRatio), 2);

			if($amount <= 0.0) {
				continue;
			}

			$eAmortizationKept = new Amortization([
				'asset' => $eAssetKept,
				'amount' => $amount,
				'type' => $eAmortization['type'],
				// La veille de la reprise au plus tard : la période de sortie se date du jour de la cession, qui ouvre
				// le plan de la part conservée
				'date' => min($eAmortization['date'], date('Y-m-d', strtotime($eAssetKept['resumeDate'].' - 1 day'))),
				'financialYear' => $eAmortization['financialYear'],
			]);

			AmortizationLib::create($eAmortizationKept);

			if($eAmortization['type'] === Amortization::TRANSFER) {
				$transferred += $amount;
			}

		}

		$balance -= $transferred;

		self::clearCacheByAsset($eAssetKept);

		// La part conservée naît avant ses mouvements (`AssetLib::disposePartially()`) : elle entre dans
		// le dérogatoire avec eux, comme une fiche dépréciée par `create()`, relue pour la même raison.
		if($copied > 0) {
			AssetLib::update(AssetLib::getById($eAssetKept['id']), ['isExcess']);
		}

		$balance = round($balance, 2);

		if($balance <= 0.0 or \asset\AmortizationLib::isAmortizable($eAssetKept) === FALSE) {
			return;
		}

		RevisionLib::create(new Revision([
			'asset' => $eAssetKept,
			'type' => Revision::DEPRECIATION,
			'date' => $eAssetKept['resumeDate'],
			'financialYear' => \financialYear\FinancialYearLib::getOpenFinancialYearByDate($eAssetKept['resumeDate']),
			'depreciation' => new Depreciation(),
			'amortizableBase' => round(AssetLib::getAmortizableBase($eAssetKept, 'economic') - (float)$eAssetKept['economicAmortization'] - $balance, 2),
			'durationOld' => NULL,
			'durationNew' => NULL,
			'reason' => NULL,
		]));

	}

	/**
	 * Supprime un mouvement avec la révision de plan qu'il a ouverte : la base de ce segment a été
	 * calculée sur le mouvement, et le plan repartirait sinon d'une valeur que plus rien ne justifie.
	 */
	public static function delete(Depreciation $e): void {

		$e->expects(['id', 'asset']);

		Depreciation::model()->beginTransaction();

			foreach(RevisionLib::getByDepreciation($e) as $eRevision) {
				RevisionLib::delete($eRevision);
			}

			parent::delete($e);

			self::clearCacheByAsset($e['asset']);

			// La fiche sort du dérogatoire si ce mouvement était le seul à l'y avoir fait entrer, comme
			// `create()` l'y a fait entrer : relue pour la même raison.
			AssetLib::update(AssetLib::getById($e['asset']['id']), ['isExcess']);

		Depreciation::model()->commit();

	}

	/**
	 * Une dépréciation datée du jour de la sortie ou d'après, saisie quand le bien était encore à l'actif, n'a
	 * plus d'objet : la dépréciation s'apprécie à chaque clôture (PCG art. 214-15), et un bien sorti n'y est
	 * plus. La sortie ne solde donc que celle des clôtures précédentes (PCG art. 1212-29).
	 *
	 * Aucune n'est encore écrite au journal : la sortie se date dans l'exercice en cours, et une dépréciation
	 * ne s'écrit qu'à la clôture, une fois le dernier jour de l'exercice révolu.
	 */
	public static function deleteFromDisposal(Asset $eAsset, string $disposalDate): void {

		foreach(self::getByAsset($eAsset)->find(fn($e) => $e['date'] >= $disposalDate) as $eDepreciation) {
			self::delete($eDepreciation);
		}

	}

	/** Une dépréciation ne survit pas à son exercice, et part avec ce que `delete()` emporte. */
	public static function deleteByFinancialYear(\financialYear\FinancialYear $eFinancialYear): void {

		$cDepreciation = Depreciation::model()
			->select(['id', 'asset'])
			->whereFinancialYear($eFinancialYear)
			->getCollection();

		foreach($cDepreciation as $eDepreciation) {
			self::delete($eDepreciation);
		}

	}

	/** Les mouvements d'une fiche, chacun avec ce que `delete()` emporte. */
	public static function deleteByAsset(Asset $eAsset): void {

		if($eAsset->exists() === FALSE) {
			return;
		}

		foreach(self::getByAsset($eAsset) as $eDepreciation) {
			self::delete($eDepreciation);
		}

		self::clearCacheByAsset($eAsset);

	}
}

?>
