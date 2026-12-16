<?php
namespace vat;

/**
 * Taxe sur le chiffre d'affaires des exploitants agricoles (CGI, art. 302 bis MB), qui finance le
 * développement agricole et rural.
 *
 * Elle se déclare une fois par an, sur la case 4220 que portent les trois formulaires : ligne 50 de
 * l'annexe 3310-A, ligne 37 du 3517-S, ligne 31 du 3517-AGR.
 *
 * Règles transcrites de l'article 302 bis MB du CGI (versions en vigueur au 01/01/2025, puis au
 * 01/01/2027 dans la rédaction de l'ordonnance n° 2026-671 du 27 juillet 2026, qui ne change ni le
 * tarif ni le seuil) et du BOI-TCA-CAEA-20120912 :
 *
 *  - assiette : « le chiffre d'affaires de l'année précédente ou du dernier exercice clos », augmenté
 *    des aides PAC, hors sylviculture, conchyliculture et pêche en eau douce (II) ;
 *  - tarif : partie forfaitaire par exploitant, plus une partie variable à deux tranches (III) ;
 *  - GAEC « total » — aucun associé n'exerce à titre individuel : le forfait ET le seuil des tranches
 *    sont multipliés par le nombre d'associés, apprécié au 1er janvier (BOFiP § 140) ;
 *  - GAEC « partiel » — tous les associés exercent aussi à titre individuel : le groupement est
 *    dispensé, chaque associé déclare sur sa propre exploitation (§ 150) ;
 *  - entreprise nouvelle : exonérée l'année de sa création (§ 200).
 *
 * ⚠️ Le second alinéa du III plafonne la taxe due. Ni le CGI ni le BOFiP ne chiffrent ce plafond —
 * ils s'y réfèrent trois fois sans le donner, et les exemples du BOFiP sont explicitement calculés
 * « hors plafonnement ». getTax() ne l'applique donc pas : son résultat est un plancher, exact tant
 * que le plafond n'est pas atteint. C'est la raison pour laquelle la case 4220 n'est pas
 * pré-remplie, seulement suggérée. La rédaction en vigueur au 01/01/2027 ne mentionne plus aucun
 * plafond : son second alinéa du III ne porte plus que le prorata temporis.
 *
 * Le calcul est volontairement séparé de la collecte : getTax() est pure, donc vérifiable sans base
 * de données, quand getTaxableBase() interroge le journal.
 */
class AdarLib {

	/**
	 * Partie forfaitaire, par exploitant. L'article fixe une fourchette de 76 à 92 €, le montant
	 * exact relevant d'un arrêté : 90 € au 13/08/2026.
	 */
	const FIXED_PART_BY_FARMER = 90;

	/** Seuil de chiffre d'affaires séparant les deux tranches de la partie variable */
	const VARIABLE_THRESHOLD = 370000;

	/** Taux de la partie variable, en deçà puis au-delà du seuil, en pourcentage */
	const VARIABLE_RATE_BELOW = 0.19;
	const VARIABLE_RATE_ABOVE = 0.05;

	/** Durée de référence d'une année complète, qui sert de dénominateur au prorata */
	const FULL_YEAR_IN_DAYS = 365;

	/**
	 * Règles de TVA retenues dans l'assiette, partagées par getTaxableBase() et
	 * getSubsidyAccounts() : le détail affiché doit porter sur les mêmes écritures que le calcul,
	 * sans quoi la structure rapproche deux périmètres différents.
	 */
	const TAXABLE_VAT_RULES = [
		\journal\Operation::VAT_STD, \journal\Operation::VAT_STD_COLLECTED,
		\journal\Operation::VAT_0, \journal\Operation::VAT_0_EXPORT, \journal\Operation::VAT_0_INTRACOM,
		\journal\Operation::VAT_HC,
	];

	/** Mois sur la déclaration duquel la taxe est portée, hors déclaration annuelle */
	const DECLARATION_MONTH_LABEL = '03';

	/**
	 * Fin de vigueur de la rédaction de l'article 302 bis MB transcrite ici.
	 *
	 * Contrairement aux formulaires, dont la republication annuelle est visible sur impots.gouv.fr,
	 * un article du CGI change sans que rien ne nous prévienne — et les montants qui précèdent sont
	 * en dur. Relu sur Légifrance le 01/10/2026 : la version en vigueur au 01/01/2027 (ordonnance
	 * n° 2026-671 du 27 juillet 2026, art. 2) garde l'article sous ce numéro, avec le même tarif et le
	 * même seuil, et ne porte aucune fin de vigueur. La date retenue ici n'en est donc pas une : c'est
	 * une relecture annuelle. Son IV renvoie désormais la déclaration aux articles L. 161-1, L. 171-1 et
	 * L. 171-2 du code des impositions sur les biens et services, donc à un décret, que la relecture
	 * suivante devra lire : getTaxYears() choisit la déclaration qui porte la taxe d'après le BOFiP,
	 * écrit sur l'ancien IV.
	 */
	const RULES_VALID_UNTIL = '2028-01-01';

	/** Combien de mois à l'avance on veut être prévenu de cette échéance */
	const RULES_NOTICE_IN_MONTHS = 6;

	/**
	 * La transcription de l'article arrive-t-elle à échéance, ou l'a-t-elle dépassée ?
	 *
	 * Le cron de veille des formulaires s'en sert pour rappeler à l'équipe d'aller relire le
	 * texte : le forfait n'est fixé qu'entre 76 et 92 € par l'article, le montant exact relevant d'un
	 * arrêté, et les taux comme le seuil peuvent bouger.
	 */
	public static function areRulesExpiring(?string $today = NULL): bool {

		$today ??= \Clock::date();

		return ($today >= date('Y-m-d', strtotime(self::RULES_VALID_UNTIL.' - '.self::RULES_NOTICE_IN_MONTHS.' months')));

	}

	/**
	 * Montant de la taxe, plafonnement non appliqué (cf. l'avertissement en tête de classe).
	 *
	 * @param float $base Chiffre d'affaires taxable, cf. getTaxableBase()
	 * @param int $farmers Nombre d'exploitants : les associés d'un GAEC total, 1 partout ailleurs
	 * @param ?int $days Durée de l'annuelle déclarée en jours, quand elle ne couvre pas une année
	 *                   entière ; NULL sinon (getProrataDays()).
	 */
	public static function getTax(float $base, int $farmers = 1, ?int $days = NULL, int $precision = 2): float {

		// Un exercice de plus de 365 jours n'ouvre pas droit à une taxe majorée : le prorata ne
		// joue qu'à la baisse
		$prorata = ($days === NULL) ? 1.0 : min(1.0, $days / self::FULL_YEAR_IN_DAYS);

		// Un chiffre d'affaires négatif — plus d'avoirs que de ventes sur l'exercice — ne rend pas
		// la partie variable négative, ce qui viendrait en déduction du forfait
		$base = max(0.0, $base);

		// Le forfait comme le seuil sont multipliés par le nombre d'exploitants : c'est la règle des
		// GAEC totaux, et elle est neutre partout ailleurs, où l'on compte un seul exploitant
		$farmers = max(1, $farmers);

		$threshold = self::VARIABLE_THRESHOLD * $farmers * $prorata;
		$fixed = self::FIXED_PART_BY_FARMER * $farmers * $prorata;

		$variable =
			min($base, $threshold) * self::VARIABLE_RATE_BELOW / 100
			+ max(0.0, $base - $threshold) * self::VARIABLE_RATE_ABOVE / 100;

		return round($fixed + $variable, $precision);

	}

	/**
	 * Nombre d'exploitants sur lequel porte le forfait, et le seuil des tranches avec lui.
	 *
	 * Seul un GAEC total en compte plusieurs. Le nombre d'associés s'apprécie au 1er janvier de
	 * l'année au titre de laquelle la taxe est due (BOFiP § 140) ; l'exercice porte la valeur
	 * renseignée pour sa propre période, c'est la meilleure approximation dont on dispose.
	 */
	public static function getFarmers(\financialYear\FinancialYear $eFinancialYear): int {

		$eFinancialYear->expects(['gaecFormat', 'associates']);

		if($eFinancialYear['gaecFormat'] !== \financialYear\FinancialYear::TOTAL) {
			return 1;
		}

		return max(1, (int)$eFinancialYear['associates']);

	}

	/**
	 * La taxe est-elle à déclarer sur cette période ?
	 *
	 * Elle l'est si la période porte l'année d'une taxe (getTaxYear()), sauf deux cas qui ne la doivent
	 * jamais : l'année de création (BOFiP § 200), et le GAEC partiel, dispensé parce que ses associés
	 * déclarent chacun sur leur exploitation individuelle (§ 150).
	 *
	 * @param ?int $year Année au titre de laquelle la période porte la taxe, NULL si elle n'en porte aucune
	 * @param ?int $createdYear Année de création de la structure ; NULL quand elle est inconnue, et
	 *                          l'exonération ne peut alors pas être présumée. Les appelants passent
	 *                          Structure.startedAt, qui est l'année de début de PRODUCTION : c'est un
	 *                          proxy de l'année de création, les deux ne coïncidant pas toujours.
	 */
	public static function isDue(?int $year, ?int $createdYear = NULL, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): bool {

		if($eFinancialYear->notEmpty() and $eFinancialYear['gaecFormat'] === \financialYear\FinancialYear::PARTIAL) {
			return FALSE;
		}

		if($year === NULL) {
			return FALSE;
		}

		return ($createdYear === NULL or $createdYear !== $year);

	}

	/**
	 * L'année au titre de laquelle une période porte la taxe, NULL si elle n'en porte aucune.
	 *
	 * @param array $periods Les périodes calculées de la structure (VatLib::getAllPeriodForStructure()). Une
	 *                       déclaration déposée sous des bornes qu'aucune règle ne produit y est ajoutée, et
	 *                       concourt avec elles.
	 */
	public static function getTaxYear(array $period, array $periods): ?int {

		$key = $period['from'].'|'.$period['to'];

		if(array_find($periods, fn(array $periodComputed) => $periodComputed['from'].'|'.$periodComputed['to'] === $key) === NULL) {
			$periods[] = $period;
		}

		return self::getTaxYears($periods)[$key] ?? NULL;

	}

	/**
	 * L'année que porte chaque période de la structure, rangée par « from|to ». La taxe est due une fois par
	 * an, sur une seule déclaration (BOI-TCA-CAEA § 110), choisie dans cet ordre pour l'année N :
	 *
	 * 1. la CA3 du mois ou du trimestre qui couvre mars N (§ 190) ;
	 * 2. sinon l'annuelle dont l'échéance tombe en N : elle indique « les éléments de la TVA afférente à
	 *    l'année précédente » (§ 110), et la taxe de N est déclarée sur la 3517-AGR « mentionnant le chiffre
	 *    d'affaires réalisé dans l'année N - 1 » (§ 210, exemple 2). Une CA12AE porte donc l'année où elle se
	 *    dépose ; deux annuelles échues la même année (intercalaire, exercice court), la première ;
	 * 3. sinon la première déclaration échue en N, qui est la « première déclaration de TVA déposée l'année
	 *    au titre de laquelle la taxe est due » (§ 210) : le passage du trimestriel à l'annuel laisse l'année
	 *    sans CA3 de mars ni annuelle échue. Seulement si une période couvre mars N : au-delà du dernier
	 *    exercice, le dernier trimestre porterait l'année d'un premier trimestre qui n'est pas encore calculé.
	 *
	 * Le BOFiP ne traite pas le changement de fréquence : l'ordre est retenu par l'utilisatrice le 13/09/2026.
	 * Il ne produit jamais deux déclarations pour la même année. Du passage de l'annuel au trimestriel, c'est
	 * le premier trimestre qui porte N, et non la CA12A de N - 1.
	 *
	 * L'échéance lue est celle que la règle calcule : l'année d'une taxe ne dépend pas de la date à laquelle
	 * une déclaration a été enregistrée.
	 */
	public static function getTaxYears(array $periods): array {

		usort($periods, fn(array $period1, array $period2) => [$period1['limit'], $period1['from']] <=> [$period2['limit'], $period2['from']]);

		$isAnnual = fn(array $period) => (VatLib::getVatFrequency(VatLib::getFinancialYearForCerfa($period)) === \financialYear\FinancialYear::ANNUALLY);
		$limitYear = fn(array $period) => (int)mb_substr($period['limit'], 0, 4);

		$years = array_unique(array_map($limitYear, $periods));
		sort($years);

		$taxYears = [];

		foreach($years as $year) {

			$march = $year.'-'.self::DECLARATION_MONTH_LABEL.'-01';

			$periodMarch = array_find($periods, fn(array $period) => ($period['from'] <= $march and $march <= $period['to']));

			if($periodMarch !== NULL and $isAnnual($periodMarch) === FALSE) {
				$periodCarrying = $periodMarch;
			} else {
				$periodCarrying = array_find($periods, fn(array $period) => ($isAnnual($period) and $limitYear($period) === $year));
			}

			if($periodCarrying === NULL and $periodMarch !== NULL) {
				$periodCarrying = array_find($periods, fn(array $period) => $limitYear($period) === $year);
			}

			if($periodCarrying !== NULL) {
				$taxYears[$periodCarrying['from'].'|'.$periodCarrying['to']] = $year;
			}

		}

		return $taxYears;

	}

	/**
	 * Durée sur laquelle la partie forfaitaire et le seuil sont ramenés, NULL quand ils sont entiers.
	 *
	 * Le BOFiP les ajuste prorata temporis quand la taxe est acquittée sur l'annuelle (§ 190) : seule une
	 * annuelle de moins d'un an les réduit. Jamais l'année qui suit la création, qui acquitte « le montant
	 * total de la partie forfaitaire » sur ses seuls mois d'activité (§ 200).
	 */
	public static function getProrataDays(array $period, int $year, ?int $createdYear = NULL): ?int {

		if(VatLib::getVatFrequency(VatLib::getFinancialYearForCerfa($period)) !== \financialYear\FinancialYear::ANNUALLY) {
			return NULL;
		}

		if($createdYear === $year - 1) {
			return NULL;
		}

		$days = (int)new \DateTime($period['from'])->diff(new \DateTime($period['to']))->days + 1;

		return ($days < self::FULL_YEAR_IN_DAYS) ? $days : NULL;

	}

	/**
	 * Exercice sur lequel la taxe est assise : « le chiffre d'affaires de l'année précédente ou du
	 * dernier exercice clos » (CGI, art. 302 bis MB, II), l'exemple du BOI-TCA-CAEA le calculant « par
	 * référence au chiffre d'affaires réalisé dans l'année N - 1 ».
	 *
	 * C'est le dernier exercice clos avant le 1er janvier de l'année au titre de laquelle la taxe est due
	 * (getTaxYear()), et non le précédent de l'exercice qui affiche la période : depuis qu'une période peut
	 * être gouvernée par un autre exercice que celui qui l'affiche, deux années retomberaient sur le même.
	 * Deux années n'ont le même exercice que si aucun ne se clôt entre elles : un exercice long, ou un trou
	 * entre deux exercices. Sans exercice clos avant cette date, on s'en tient à celui de la période, et
	 * l'assiette est fausse quand la taxe est due dès le premier exercice : le premier trimestre d'un
	 * exercice décalé qui couvre le mois de mars suivant l'année de création.
	 */
	public static function getTaxableFinancialYear(int $year, \financialYear\FinancialYear $eFinancialYear): \financialYear\FinancialYear {

		$eFinancialYearTaxable = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereEndDate('<', $year.'-01-01')
			->sort(['endDate' => SORT_DESC])
			->get();

		return $eFinancialYearTaxable->notEmpty() ? $eFinancialYearTaxable : $eFinancialYear;

	}

	/**
	 * Chiffre d'affaires taxable de l'exercice, hors TVA.
	 *
	 * Périmètre transcrit du BOI-TCA-CAEA :
	 *  - § 80, ce qui entre : livraisons et prestations soumises à la TVA, mais aussi celles qui n'y
	 *    sont pas soumises (ventes à distance, territorialité), celles qui en sont exonérées et
	 *    celles réalisées en franchise ou en suspension de taxe — d'où toutes les règles de vente
	 *    ci-dessous, et non les seules règles taxées. S'y ajoutent les paiements accordés au titre
	 *    des soutiens directs de la PAC, que le II de l'article nomme expressément ;
	 *  - § 100, ce qui en sort : cessions d'éléments de l'actif immobilisé (757), livraisons à
	 *    soi-même et autres recettes à caractère exceptionnel (classe 77). Aucune n'est en classe
	 *    70, elles sont donc déjà hors du périmètre.
	 *
	 * Les soutiens directs sont cherchés sur DEUX comptes, et non sur le seul 744 que son nom
	 * désignerait. La pratique comptable agricole les passe couramment en 745 : « les aides DPB,
	 * paiement vert, paiement redistributif sur les 52 premiers hectares et complément jeune
	 * agriculteur […] le compte de produit à utiliser est le 745400 » (Afocg, bulletin n° 130,
	 * comptabilisation des DPB et des aides PAC). Ne balayer que le 744 laisserait donc dehors les
	 * aides de la majorité des exploitations.
	 *
	 * VAT_HCA est la seule règle écartée : son libellé le dit, « hors chiffre d'affaires ».
	 *
	 * ⚠️ Seules les recettes encaissées devraient compter (§ 80, § 110) : les écritures sont lues à leur date,
	 * et une comptabilité d'engagement y fait entrer le facturé non encaissé. Sujet ouvert à part le 13/09/2026.
	 *
	 * ⚠️ Le § 50 exclut aussi les revenus de la sylviculture, de la conchyliculture et de la pêche en
	 * eau douce. Ce sont des activités, qu'aucun numéro de compte ne distingue : la base les inclut
	 * donc, et l'utilisateur doit corriger la case 4220 s'il en réalise. C'est une raison de plus
	 * pour laquelle cette case est suggérée, jamais pré-remplie.
	 *
	 * Le périmètre est celui des écritures que porte l'exercice (colonne financialYear), et non ses
	 * dates : le chiffre d'affaires est celui de l'exercice clos, et une écriture restée dans son
	 * exercice après un changement de SIRET, datée après sa clôture, n'appartient pas au suivant.
	 */
	public static function getTaxableBase(\financialYear\FinancialYear $eFinancialYear): float {

		 return \journal\Operation::model()
			->select([
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -1 * amount))', 'float'),
			])
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_PAC_DIRECT_ACCOUNT_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::INCOME_GRANT_CLASS.'%'),
			)
			->whereVatRule('IN', self::TAXABLE_VAT_RULES)
			->whereFinancialYear($eFinancialYear)
			->get()['amount'] ?? 0.0;
	}

	/**
	 * Comptes de subvention de la période, avec leur solde, pour que la structure compose elle-même
	 * la part des paiements directs.
	 *
	 * Le numéro de compte ne dit pas le pilier de la PAC, et c'est le pilier qui décide : l'annexe I
	 * du règlement (CE) n° 73/2009, que le II de l'article 302 bis MB désigne, ne couvre que le
	 * premier, aides découplées et aides couplées. L'ICHN, les MAEC et l'aide bio en sont dehors.
	 * Mesuré sur les 53 structures du parc qui portent des écritures en 74x le 02/10/2026 : le 745
	 * porte 7 ICHN, le 744 des MAEC et de l'aide bio, le 743 une aide couplée, et un compte 740 que
	 * le calcul ne regarde pas porte 81 058,96 €. Aucune règle de compte ne peut donc être exacte,
	 * d'où le choix de montrer plutôt que de trier.
	 *
	 * Le 747 est seul écarté : il porte la quote-part d'une subvention d'investissement virée au
	 * résultat, donc un étalement comptable et non une aide encaissée sur la période.
	 *
	 * @return list<array{accountLabel: string, description: ?string, amount: float}>
	 */
	public static function getSubsidyAccounts(\financialYear\FinancialYear $eFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -1 * amount))', 'float'),
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SUBVENTION_ACCOUNT_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS.'%')
			->whereVatRule('IN', self::TAXABLE_VAT_RULES)
			->whereFinancialYear($eFinancialYear)
			->group('accountLabel')
			->getCollection();

		if($cOperation->empty()) {
			return [];
		}

		$cAccount = \account\Account::model()
			->select(['class', 'description'])
			->whereFinancialYear($eFinancialYear)
			->whereClass('LIKE', \account\AccountSetting::PRODUCT_SUBVENTION_ACCOUNT_CLASS.'%')
			->getCollection();

		$descriptions = [];

		foreach($cAccount as $eAccount) {
			$descriptions[\account\AccountLabelLib::pad($eAccount['class'])] = $eAccount['description'];
		}

		$accounts = [];

		foreach($cOperation as $eOperation) {

			if(round($eOperation['amount'], 2) === 0.0) {
				continue;
			}

			$accountLabel = \account\AccountLabelLib::pad($eOperation['accountLabel']);

			$accounts[] = [
				'accountLabel' => $accountLabel,
				'description' => $descriptions[$accountLabel] ?? NULL,
				'amount' => round($eOperation['amount'], 2),
			];

		}

		usort($accounts, fn($first, $second) => $second['amount'] <=> $first['amount']);

		return $accounts;

	}

}
?>
