<?php
namespace taxReturn;

/**
 * La section B de la 2139-B (incrément 3 de la liasse fiscale) : du résultat comptable FK/FL au
 * résultat fiscal FS/FT, le revenu brut social HM à HP, et les renseignements du bas du feuillet.
 *
 * Spécification validée le 26/09/2026 (règles R53 à R78, questions V1 à V7 tranchées telles que
 * proposées), cas limites CL-86 à CL-113.
 *
 * Trois natures de case :
 * - pré-calculée : OTF la remplit depuis les comptes ou le registre, et la recalcule à chaque
 *   ouverture ; elle se saisit manuellement, sauf FK et FL (R66, V1) ;
 * - saisie : OTF ne sait pas la calculer, elle reste vide et à renseigner tant que personne ne l'a
 *   remplie ; vide et zéro sont deux choses (R70) ;
 * - saisie manuellement : une pré-calculée dont la valeur a été remplacée, qui garde la valeur
 *   calculée au moment de la saisie pour signaler ensuite un calcul qui a changé (R68).
 *
 * Le calcul est pur : il reçoit les saisies telles qu'elles s'enregistrent (R67), une case ou une
 * ligne de détail par entrée, et ne lit rien en base (Result.t.php).
 */
class ResultLib {

	/**
	 * Les rémunérations non déductibles de FM, selon la forme juridique de l'exercice (R54,
	 * BOI-BA-BASE-20-30-40-10 § 40 et § 120). Le conjoint, payé en 641, n'y est pas (§ 50), et la notice 2139-NOT-SD
	 * de 2026, rubrique EX, ne limite pas sa déduction : « Le salaire versé au conjoint de l’exploitant qui participe
	 * effectivement à l’exercice de la profession est totalement déductible, y compris en l'absence d'adhésion à un
	 * centre ou organisme mixte de gestion agréé (CGA ou OMGA), s’il a donné lieu au paiement des cotisations
	 * sociales. » 64116 non plus (e2) : l'ANC 2020-04 le nomme « Rémunérations (associés d'exploitation) », un statut
	 * du code rural (article L. 321-6) dont la rémunération est déductible (même BOFIP, § 100).
	 */
	const COMPENSATION_INDIVIDUAL = ['644'];
	const COMPENSATION_COMPANY = ['644', '64117'];

	/**
	 * Les pistes de FM d'une société (R54, R55, Y10), chacune dès que son compte a un solde : 64116, dont le
	 * libellé « associés » invite à y ranger les rémunérations des associés de la société, et 6413, un
	 * compte de salariés dans le plan de Ouvretaferme où les cabinets les rangent aussi (deux structures
	 * de la dev).
	 */
	const COMPENSATION_HINTS = ['64116', '6413'];

	/**
	 * Les « dont » de la section B, avec la case dont chacun n'est qu'une partie (R63, R78) : ni l'un ni
	 * l'autre ne s'additionne, mais une saisie par-dessus le calcul (R66) peut faire dépasser sa ligne.
	 */
	const PARTS = ['HK' => 'FP', 'HL' => 'FR'];

	/**
	 * Les groupes de lignes de détail : FP, FR, et le cadre C du 2139-E, qui fait HK et une ligne de FP
	 * (R58, R59). Le cadre C a un code qui ne ressemble à aucun code du Cerfa, comme UNVENTILATED_SALES.
	 */
	const REINTEGRATIONS = 'FP';
	const DEDUCTIONS = 'FR';
	const PROVISIONS = 'provisions';

	/**
	 * HM, les déductions fiscales que l'assiette sociale n'admet pas (2139-NOT-SD, rubrique HM ; article
	 * R. 136-2 du code de la sécurité sociale). Deux lignes s'y calculent : la déduction exceptionnelle
	 * de HL, et pour un entrepreneur individuel la CSG déductible passée en charges au 6379, donc en EV,
	 * que la notice y fait réintégrer. Le reste se saisit en lignes libres et seulement s'il a été déduit
	 * en FR : l'abattement de l'article 73 B pratiqué en ligne e de la page 1 n'est pas dans FR, et
	 * l'à-valoir de l'article 72 F passé en 646 est déjà dans EY.
	 */
	const SOCIAL_ADDITIONS = 'HM';
	const EXCEPTIONAL_DEDUCTION = 'exceptional';
	const DEDUCTIBLE_CONTRIBUTIONS = 'csgDeductible';
	const DEDUCTIBLE_CONTRIBUTIONS_ACCOUNT = '6379';

	/**
	 * Les comptes où se trouvent parfois les indemnités journalières, que la notice 2139 retire en HN
	 * quand elles sont portées en produits. Aucun compte ne leur est propre : en dev le 14/10/2026, les
	 * seules trouvées sont en 7587, qu'une autre structure emploie pour une assurance, et le seul 791
	 * employé porte des indemnités d'assurance. D'où une alerte au conditionnel, jamais un calcul.
	 */
	const REPLACEMENT_INCOME_ACCOUNTS = ['7587', '791'];

	/**
	 * Les comptes des amendes et pénalités, que l'article 39, 2 du CGI ne laisse pas déduire. Le plan comptable général
	 * leur donne 6582, ses autres 658 n'en étant pas, et le plan agricole n'a que 658, avec d'autres charges : d'où une
	 * alerte au conditionnel, jamais un calcul.
	 */
	const PENALTIES_ACCOUNTS_AGRICULTURAL_PLAN = ['658'];
	const PENALTIES_ACCOUNTS_GENERAL_PLAN = ['6582'];

	/**
	 * Les lignes pré-calculées, sous la clé qui les distingue des lignes libres dans leur groupe.
	 */
	const LONG_LOSS = 'longLoss';
	const NOT_DEDUCTIBLE = 'notDeductible';
	const LONG_GAIN = 'longGain';

	/**
	 * Les plus-values à court terme exonérées (articles 151 septies, 151 septies A et 238 quindecies du
	 * CGI), que la notice déduit en FR (2139-NOT-SD, rubrique FR) : la ligne reprend la case de la
	 * ligne 7 de la page 1, où l'exonération se saisit une seule fois.
	 */
	const SHORT_EXEMPT = 'shortExempt';

	/**
	 * La déduction pour épargne de précaution, ligne fixe de FR (R61 précisée le 27/09/2026, W1) : présente
	 * sur toute liasse, vide tant qu'elle n'est pas saisie, jamais calculée ni marquée à renseigner. Elle a
	 * une clé pour que la ligne l de la page 1 et l'écart de CL-127 la retrouvent, ce qu'une ligne libre ne
	 * permet pas.
	 */
	const DEP = 'dep';

	/**
	 * La CSG non déductible et la CRDS, ligne fixe du cadre C (R60 précisée le 28/09/2026) : saisie comme
	 * la DEP, jamais calculée, les comptes mêlant tout en 646. Elle a une clé pour que HN la retrouve
	 * (R65) : la notice la retire du revenu brut social d'un entrepreneur individuel, qui la compte sinon
	 * deux fois, par EY et par HK (2139-NOT-SD, rubrique HN).
	 */
	const SOCIAL_CONTRIBUTIONS = 'csg';

	/**
	 * Les indemnités pour congés à payer et leurs charges sociales et fiscales, seconde ligne fixe du
	 * cadre C (Y1, R59 et R60) : saisie comme la CSG, jamais calculée, les comptes ne distinguant pas la
	 * charge à payer qui les porte. Contrairement à la CSG, aucune case ne la reprend seule.
	 */
	const PAID_LEAVE = 'paidLeave';

	/**
	 * L'étalement d'une plus-value à court terme (article 39 quaterdecies du CGI), deux lignes fixes saisies
	 * comme la DEP (R87 corrigée, e4) : la part différée de l'exercice se déduit en FR, les fractions des
	 * exercices précédents se réintègrent en FP. Elles ont une clé pour que la ligne m de la page 1 ne
	 * prenne que la fraction comprise dans FS (BOI-IR-PAS-20-10-20-20 § 30).
	 */
	const SHORT_DEFERRED = 'shortDeferred';
	const SHORT_REPORTED = 'shortReported';

	/**
	 * Les déductions pour épargne de précaution, pour investissement et pour aléas réintégrées dans
	 * l'exercice, une ligne fixe de FP saisie comme la DEP. Elle a une clé parce que le bénéfice qui borne
	 * la DEP se prend avant elles (BOI-BA-BASE-30-45-20 § 230).
	 */
	const DEP_REPORTED = 'depReported';

	/**
	 * La quote-part des charges financières que le compte de l'exploitant débiteur rend non déductible
	 * (BOI-BIC-CHG-50-40-20120912 § 30), calculée par `OperatorDebitLib`. Elle est extra-comptable :
	 * rien ne la porte dans les comptes, seule la ligne de FP la fait entrer dans le résultat fiscal.
	 */
	const OPERATOR_DEBIT = 'operatorDebit';

	/**
	 * Les créances du bilan d'ouverture du premier exercice au réel après le micro-BA, hors taxes et après
	 * l'abattement de 87 % (article 72 E bis du CGI), et les reprises des subventions d'équipement attribuées
	 * sous le micro-BA, qui ne sont pas retenues (BOI-BA-REG-40-10-10 § 460), calculées par
	 * `TaxSystemChangeLib`. Comme `OPERATOR_DEBIT`, rien ne les porte dans les comptes.
	 */
	const ENTRY_RECEIVABLES = 'entryReceivables';
	const MICRO_GRANTS = 'microGrants';

	/**
	 * La fraction des subventions d'équipement non encore rapportée, comprise dans le dernier exercice au réel avant le
	 * micro-BA (CGI ann. III, art. 38 sexdecies OD), calculée par `TaxSystemChangeLib::getGrantsLeft()`. Comme
	 * `OPERATOR_DEBIT`, rien ne la porte dans les comptes.
	 */
	const GRANTS_LEFT = 'grantsLeft';

	/**
	 * Les amortissements différés en contravention à l'article 39 B du CGI, saisis sur les cessions de
	 * l'exercice. Ils majorent la plus-value du cadre E ou en diminuent la moins-value (article 39
	 * duodecies 2 b et 4 b du CGI) sans avoir jamais été comptabilisés : le résultat comptable porte la
	 * plus-value comptable, et cette ligne de FP lui ajoute l'écart (BOI-BIC-PVMV-20-10 § 320 et § 390,
	 * 16 500 € comptables et 21 000 € fiscaux).
	 */
	const DISPOSAL_DEFERRED = 'disposalDeferred';

	/**
	 * La charge écrite au 657 ou au 675 pour un bien sinistré dont l'assureur accorde l'indemnité après l'exercice
	 * de la sortie. La cession se constate entière dans l'exercice de l'accord (BOI-BIC-PVMV-20-30-10 § 380) : la
	 * charge se réintègre dans l'exercice de la sortie, puis se déduit dans celui de l'accord, où le cadre E porte la
	 * cession entière (`FixedAssetLib::classifyLoss()`).
	 */
	const LOSS_REINTEGRATED = 'lossReintegrated';
	const LOSS_DEDUCTED = 'lossDeducted';

	/**
	 * L'amortissement comptable qui excède le fiscal se réintègre en FN, sans écriture, et la fraction réintégrée est
	 * admise en déduction à la cession du bien ou hors comptabilité sur sa durée résiduelle d'usage
	 * (BOI-BIC-AMT-10-40-10 § 40). Cette ligne de FR déduit, quand le fiscal rattrape l'économique, ce que le plan des
	 * fiches de l'exercice en rend, et dans l'exercice de la sortie ce que le cadre E retranche de la valeur nette
	 * fiscale (`FixedAssetLib::getExcessReintegration()`, décidé le 2026-12-01). Qu'un exercice où l'annuité fiscale
	 * dépasse l'économique déduise ce rattrapage au lieu de le doter au 145 tant que le cumul fiscal n'a pas pris
	 * d'avance est une lecture déduite des textes (`AmortizationLib::computeTheoricTable()`), pas un texte.
	 */
	const REINTEGRATED_DEDUCTED = 'reintegratedDeducted';

	/**
	 * La part non déductible des dépréciations d'immobilisations, que la structure décide sur chaque dotation
	 * (`\asset\DepreciationLib::getNonDeductibleMovements()`) : sa dotation de l'exercice est une ligne du cadre C, comme
	 * toute provision non déductible, et ses reprises une ligne de FR, le produit d'une provision non déduite n'étant pas
	 * imposable (BOI-BIC-PROV-40-10-10 § 430). La notice 2139-NOT-SD ne nomme pas ces reprises dans la liste de FR, qui
	 * s'ouvre par « notamment » : la ligne est une lecture du formulaire, faute d'autre case.
	 */
	const DEPRECIATION_NOT_DEDUCTIBLE = 'depreciationNotDeductible';
	const DEPRECIATION_RECOVERED = 'depreciationRecovered';

	const PRECOMPUTED_LINES = [
		self::REINTEGRATIONS => [self::LONG_LOSS, self::DISPOSAL_DEFERRED, self::LOSS_REINTEGRATED, self::NOT_DEDUCTIBLE, self::SHORT_REPORTED, self::DEP_REPORTED, self::OPERATOR_DEBIT, self::ENTRY_RECEIVABLES, self::GRANTS_LEFT],
		self::DEDUCTIONS => [self::LONG_GAIN, self::LOSS_DEDUCTED, self::REINTEGRATED_DEDUCTED, self::DEPRECIATION_RECOVERED, self::SHORT_EXEMPT, self::DEP, self::SHORT_DEFERRED, self::MICRO_GRANTS],
		self::PROVISIONS => [self::DEPRECIATION_NOT_DEDUCTIBLE, self::SOCIAL_CONTRIBUTIONS, self::PAID_LEAVE],
		self::SOCIAL_ADDITIONS => [self::EXCEPTIONAL_DEDUCTION, self::DEDUCTIBLE_CONTRIBUTIONS],
	];

	/** Les lignes à clé qui se saisissent sans calcul, et s'affichent même vides. */
	const ENTERED_LINES = [self::DEP, self::SOCIAL_CONTRIBUTIONS, self::PAID_LEAVE, self::SHORT_DEFERRED, self::SHORT_REPORTED, self::DEP_REPORTED];

	/**
	 * Les cases de la section B et du bas du feuillet, dans l'ordre du formulaire, avec leur nature.
	 * FK et FL ne se saisissent pas manuellement (V1) ; GB et GC restent vides en comptabilité hors
	 * taxes mais se saisissent pour qui tient autrement (R76).
	 */
	const ENTRY = 'entry';
	const PRECOMPUTED = 'precomputed';
	const COPIED = 'copied';

	const CASES = [
		'FK' => self::COPIED,
		'FL' => self::COPIED,
		'FM' => self::PRECOMPUTED,
		'FN' => self::PRECOMPUTED,
		'FO' => self::ENTRY,
		'FP' => self::PRECOMPUTED,
		'HK' => self::PRECOMPUTED,
		'FQ' => self::ENTRY,
		'JS' => self::ENTRY,
		'FR' => self::PRECOMPUTED,
		'HL' => self::ENTRY,
		'FS' => self::PRECOMPUTED,
		'FT' => self::PRECOMPUTED,
		'HM' => self::PRECOMPUTED,
		'HN' => self::PRECOMPUTED,
		'HO' => self::PRECOMPUTED,
		'HP' => self::PRECOMPUTED,
		'HA' => self::ENTRY,
		'HB' => self::ENTRY,
		'HC' => self::ENTRY,
		'HD' => self::ENTRY,
		'HE' => self::ENTRY,
		'HF' => self::ENTRY,
		self::VAT_LIABILITY => self::ENTRY,
		'GA' => self::PRECOMPUTED,
		'GB' => self::ENTRY,
		'GC' => self::ENTRY,
	];

	/**
	 * Les surfaces, saisies en hectares et ares et enregistrées en ares (R69), celles de la 2139 puis celles de la
	 * 2151-ter ; l'effectif moyen, seul montant qui accepte une décimale, à la 2139 puis à la 2151-ter avec ses
	 * apprentis et ses handicapés.
	 */
	const AREAS = ['HB', 'HC', 'HD', 'HE', 'HF', ...Form2143_2026Lib::DETAILS_AREAS];
	const WORKFORCE = 'HA';
	const WORKFORCES = [self::WORKFORCE, ...Form2143_2026Lib::DETAILS_WORKFORCES];

	/**
	 * « L'exploitation est-elle totalement (1) ou partiellement (2) assujettie à la TVA ? » : la case du
	 * 2139-B n'a pas de code sur l'imprimé et ne porte que ce chiffre. Seule une structure assujettie
	 * y répond, et rien dans la comptabilité ne dit si elle l'est en totalité.
	 */
	const VAT_LIABILITY = 'TVA';
	const VAT_LIABILITY_FULL = 1;
	const VAT_LIABILITY_PARTIAL = 2;

	const COLLECTED_VAT = 'GA';

	/**
	 * Les cases saisies qui restent vides sans marque, et valent alors zéro (R114, précisée le 27/09/2026) :
	 * les réintégrations et déductions propres à une situation ou à l'outre-mer (R56, R57, R63), les terres
	 * mises à disposition par un associé, et la TVA d'une comptabilité TVA incluse (R76).
	 */
	const OPTIONAL = ['FO', 'FQ', 'JS', 'HL', 'HB', 'GB', 'GC'];

	/**
	 * La répartition de la superficie (R114) : une seule réponse attendue pour les trois, marquées ensemble
	 * tant qu'aucune n'est remplie.
	 */
	const SPLIT = ['HD', 'HE', 'HF'];

	/**
	 * Les totaux qui se saisissent manuellement (R66), et qui s'affichent en écart quand leur valeur
	 * saisie ne vaut plus la somme de leurs cases (R78).
	 */
	const TOTALS = ['FS', 'FT', 'HO', 'HP'];

	/**
	 * Ce qu'additionnent les totaux, avec le signe de chaque case : le résultat fiscal (R64), puis le
	 * revenu brut social (R65), qui compte en plus EY, les cotisations sociales personnelles de
	 * l'exploitant (incrément 1). HK et HL sont des « dont », ils ne s'ajoutent pas.
	 */
	const FISCAL = ['FK' => 1, 'FL' => -1, 'FM' => 1, 'FN' => 1, 'FO' => 1, 'FP' => 1, 'FQ' => -1, 'JS' => -1, 'FR' => -1];
	const SOCIAL = ['FK' => 1, 'FL' => -1, 'FM' => 1, 'FN' => 1, 'FO' => 1, 'FP' => 1, 'FR' => -1, 'EY' => 1, 'HM' => 1, 'HN' => -1];

	/**
	 * La section B d'un exercice.
	 *
	 * @param array $cases Les cases arrondies de l'incrément 1 (TaxReturnLib::compute()), dont FJ et EY
	 * @param array $balances Le solde de chaque numéro de compte de l'exercice
	 * @param bool $isIndividual L'exercice est celui d'une entreprise individuelle (R54)
	 * @param array $disposalTotals Les totaux du cadre E du 2139-Bis (FixedAssetLib::getDisposalTotals())
	 * @param bool $hasUnclassifiedDisposals Une cession sans fiche ou des titres à classer sont dans l'exercice (R43, R62, I11)
	 * @param ?int $collectedVat La TVA collectée des déclarations qui couvrent l'exercice, NULL si elles ne le couvrent pas (R75)
	 * @param array $entries Les cases saisies et saisies manuellement, par code : `value`, et `computed` pour une case saisie manuellement
	 * @param array $lines Les lignes de détail, par groupe (FP, FR, cadre C, HM) : `key` (NULL pour une ligne libre), `label`, `value`, `computed`
	 * @param bool $isEmpty L'exercice n'a aucune écriture (CL-144) : son résultat nul n'en est pas un
	 * @param bool $hasVat L'assujettissement à la TVA au début de l'exercice
	 * @param ?int $operatorDebit Les charges financières non déductibles du compte de l'exploitant débiteur, NULL quand il n'y a rien à réintégrer
	 * @param ?int $shortExempt La plus-value à court terme exonérée de la ligne 7 de la page 1 (DeclarationLib::getShortExempt())
	 * @param ?int $entryReceivables Les créances du bilan d'entrée à ajouter au bénéfice (TaxSystemChangeLib::getReceivables()), NULL quand il n'y en a pas
	 * @param ?int $microGrants Les reprises des subventions attribuées sous le micro-BA (TaxSystemChangeLib::getGrants()), NULL quand il n'y en a pas
	 * @param ?int $grantsLeft Les subventions non encore rapportées du dernier exercice au réel (TaxSystemChangeLib::getGrantsLeft()), NULL quand il n'y a rien à dire
	 * @param array $excessReintegration L'excédent d'amortissement des fiches à réintégrer en FN et ce qui s'en déduit en FR (FixedAssetLib::getExcessReintegration())
	 * @param array $nonDeductibleDepreciation La part non déductible des dépréciations, `dotation` au cadre C et `recovery` en FR, NULL quand il n'y en a pas (TaxReturnLib::getNonDeductibleDepreciation())
	 */
	public static function compute(
		array $cases,
		array $balances,
		bool $isIndividual,
		array $disposalTotals,
		bool $hasUnclassifiedDisposals,
		?int $collectedVat,
		array $entries,
		array $lines,
		bool $isEmpty,
		bool $hasVat,
		?int $operatorDebit,
		?int $shortExempt,
		?int $entryReceivables,
		?int $microGrants,
		?int $grantsLeft = NULL,
		array $excessReintegration = ['reintegrated' => NULL, 'deducted' => NULL, 'assets' => []],
		array $nonDeductibleDepreciation = ['dotation' => NULL, 'recovery' => NULL],
	): array {

		$result = [
			'cases' => [],
			'lines' => [],
			'accounts' => [],
			'hints' => [],
		];

		// R53
		$result['cases']['FK'] = self::copied(($cases['FJ'] > 0) ? $cases['FJ'] : NULL);
		$result['cases']['FL'] = self::copied(($cases['FJ'] < 0) ? -$cases['FJ'] : NULL);

		// R54, R55. Une réintégration est positive ou nulle (R69) : FM créditrice rend 0, et l'écart le dit (Y10)
		$compensation = $isIndividual ? self::COMPENSATION_INDIVIDUAL : self::COMPENSATION_COMPANY;
		$result['accounts']['FM'] = self::getAccounts($balances, $compensation);

		$compensationAmount = (int)round(array_sum($result['accounts']['FM']));

		$result['cases']['FM'] = self::precomputed(
			($result['accounts']['FM'] === []) ? NULL : max($compensationAmount, 0),
			$entries['FM'] ?? NULL
		);

		$result['compensationCredit'] = ($compensationAmount < 0) ? ['amount' => -$compensationAmount, 'accounts' => $result['accounts']['FM']] : [];

		if($isIndividual === FALSE) {

			foreach(self::COMPENSATION_HINTS as $prefix) {

				$hint = self::getAccounts($balances, [$prefix]);

				if(round(array_sum($hint), 2) !== 0.0) {
					// Le compte voyage dans la valeur : en clé, PHP le changerait en entier
					$result['hints'][] = [
						'account' => $prefix,
						'amount' => (int)round(array_sum($hint)),
						'accounts' => $hint,
					];
				}

			}

		}

		// L'excédent d'amortissement des fiches, auquel la structure ajoute ce qu'aucune fiche ne porte, comme la part des
		// amortissements d'un véhicule de tourisme au-delà de son plafond (article 39-4 du CGI)
		$result['cases']['FN'] = self::precomputed($excessReintegration['reintegrated'], $entries['FN'] ?? NULL);
		$result['cases']['FO'] = self::entered($entries['FO'] ?? NULL);

		// R59 : le cadre C, puis HK qui en reprend le total
		$result['lines'][self::PROVISIONS] = self::getLines(self::PROVISIONS, [
			self::DEPRECIATION_NOT_DEDUCTIBLE => $nonDeductibleDepreciation['dotation'],
		], $lines[self::PROVISIONS] ?? [], FALSE, $isIndividual);
		$result['cases']['HK'] = self::precomputed(self::sumLines($result['lines'][self::PROVISIONS]), $entries['HK'] ?? NULL);

		// R58, R60, R61, R62 : les moins-values et plus-values nettes à long terme, les amortissements
		// différés des biens cédés, et le cadre C dans FP
		$long = $disposalTotals['long'];

		$result['lines'][self::REINTEGRATIONS] = self::getLines(self::REINTEGRATIONS, [
			self::LONG_LOSS => ($long < 0) ? -$long : NULL,
			self::DISPOSAL_DEFERRED => ($disposalTotals['deferred'] > 0) ? $disposalTotals['deferred'] : NULL,
			self::LOSS_REINTEGRATED => ($disposalTotals['lossReintegrated'] > 0) ? $disposalTotals['lossReintegrated'] : NULL,
			self::NOT_DEDUCTIBLE => $result['cases']['HK']['value'],
			self::OPERATOR_DEBIT => $operatorDebit,
			self::ENTRY_RECEIVABLES => $entryReceivables,
			self::GRANTS_LEFT => $grantsLeft,
		], $lines[self::REINTEGRATIONS] ?? [], $hasUnclassifiedDisposals, $isIndividual);

		// La plus-value nette à long terme se déduit entière, qu'elle soit taxée à part, exonérée ou différée
		$result['lines'][self::DEDUCTIONS] = self::getLines(self::DEDUCTIONS, [
			self::LONG_GAIN => ($long > 0) ? $long : NULL,
			self::LOSS_DEDUCTED => ($disposalTotals['lossDeducted'] > 0) ? $disposalTotals['lossDeducted'] : NULL,
			self::REINTEGRATED_DEDUCTED => $excessReintegration['deducted'],
			self::DEPRECIATION_RECOVERED => $nonDeductibleDepreciation['recovery'],
			self::SHORT_EXEMPT => ((int)$shortExempt > 0) ? (int)$shortExempt : NULL,
			self::MICRO_GRANTS => $microGrants,
		], $lines[self::DEDUCTIONS] ?? [], $hasUnclassifiedDisposals, $isIndividual);

		$result['cases']['FP'] = self::precomputed(self::sumLines($result['lines'][self::REINTEGRATIONS]), $entries['FP'] ?? NULL);

		foreach(['FQ', 'JS'] as $code) {
			$result['cases'][$code] = self::entered($entries[$code] ?? NULL);
		}

		$result['cases']['FR'] = self::precomputed(self::sumLines($result['lines'][self::DEDUCTIONS]), $entries['FR'] ?? NULL);
		$result['cases']['HL'] = self::entered($entries['HL'] ?? NULL);

		// R64. Un résultat exactement nul s'écrit 0 en FS, et FT reste vide : c'est le zéro significatif du
		// contrôle 012 du cahier des charges EDI-TDFC, sans lequel la liasse serait rejetée faute de
		// résultat (R112 de la spécification de l'incrément 5, qui remplace CL-94 pour FS). Un exercice sans
		// écriture n'a pas de résultat, même nul, ni quand d'anciennes saisies en composeraient un : FS et FT y
		// restent vides, et seul un résultat saisi à la main passe le contrôle 012 (CL-144, CL-168)
		$fiscal = self::sum($result['cases'], self::FISCAL);

		// Y7 vide la case opposée à une saisie : le résultat signé garde ce que donne le calcul, pour l'alerte
		$result['fiscal'] = $isEmpty ? NULL : $fiscal;

		$result['cases']['FS'] = self::precomputed(($isEmpty === FALSE and $fiscal >= 0) ? $fiscal : NULL, $entries['FS'] ?? NULL);
		$result['cases']['FT'] = self::precomputed(($isEmpty === FALSE and $fiscal < 0) ? -$fiscal : NULL, $entries['FT'] ?? NULL);

		// Y7 : un bénéfice et un déficit ne se déclarent pas ensemble, saisir l'un vide l'autre
		self::clearOpposite($result['cases']);

		// R65. La notice ne demande la CSG non déductible et la CRDS en HN qu'aux entrepreneurs individuels
		$result['accounts'][self::SOCIAL_ADDITIONS] = $isIndividual ? self::getAccounts($balances, [self::DEDUCTIBLE_CONTRIBUTIONS_ACCOUNT]) : [];

		// R65 corrigée (e3) : la notice ne demande HN que « si la totalité de la CSG et la CRDS ont été
		// déclarées en rubrique EY » (2139-NOT-SD, rubrique HN). Une CSG passée au 6379 ne l'est pas, la part
		// non déductible n'est alors plus à retirer d'office, et HN reste à renseigner
		$isContributionsInEy = ($result['accounts'][self::SOCIAL_ADDITIONS] === []);

		$contributions = (int)round(array_sum($result['accounts'][self::SOCIAL_ADDITIONS]));

		// Une ligne est positive ou nulle (R69) : un 6379 créditeur ne se réintègre pas
		$result['lines'][self::SOCIAL_ADDITIONS] = self::getLines(self::SOCIAL_ADDITIONS, [
			self::EXCEPTIONAL_DEDUCTION => $result['cases']['HL']['value'],
			self::DEDUCTIBLE_CONTRIBUTIONS => ($contributions > 0) ? $contributions : NULL,
		], $lines[self::SOCIAL_ADDITIONS] ?? [], FALSE, $isIndividual);

		$result['cases']['HM'] = self::precomputed(self::sumLines($result['lines'][self::SOCIAL_ADDITIONS]), $entries['HM'] ?? NULL);
		$result['cases']['HN'] = self::precomputed(
			($isIndividual and $isContributionsInEy) ? self::getPrecomputedLine($result, self::PROVISIONS, self::SOCIAL_CONTRIBUTIONS)['value'] : NULL,
			$entries['HN'] ?? NULL
		);

		if(
			$isIndividual and
			$isContributionsInEy === FALSE
		) {
			$result['cases']['HN']['isToFill'] = ($result['cases']['HN']['value'] === NULL);
		}

		$replacementIncome = self::getAccounts($balances, self::REPLACEMENT_INCOME_ACCOUNTS);
		$replacementIncomeAmount = (int)round(-array_sum($replacementIncome));

		$result['replacementIncome'] = ($replacementIncomeAmount > 0) ? ['amount' => $replacementIncomeAmount, 'accounts' => $replacementIncome] : [];

		// Y8 : un revenu nul s'écrit 0 en HP, pour qu'un revenu calculé nul ne se lise pas comme un revenu
		// pas calculé, sauf sur un exercice sans écriture, comme FS (R112, CL-144)
		$social = self::sum($result['cases'] + ['EY' => self::copied($cases['EY'])], self::SOCIAL);

		$result['cases']['HO'] = self::precomputed(($isEmpty === FALSE and $social < 0) ? -$social : NULL, $entries['HO'] ?? NULL);
		$result['cases']['HP'] = self::precomputed(($isEmpty === FALSE and $social >= 0) ? $social : NULL, $entries['HP'] ?? NULL);

		// R74 à R76
		foreach(['HA', 'HB', 'HC', 'HD', 'HE', 'HF'] as $code) {
			$result['cases'][$code] = self::entered($entries[$code] ?? NULL);
		}

		$result['cases'][self::VAT_LIABILITY] = self::entered($entries[self::VAT_LIABILITY] ?? NULL);

		if($hasVat === FALSE) {
			$result['cases'][self::VAT_LIABILITY]['isToFill'] = FALSE;
		}

		$result['cases'][self::COLLECTED_VAT] = self::getCollectedVatEntry($collectedVat, $entries[self::COLLECTED_VAT] ?? NULL);

		foreach(['GB', 'GC'] as $code) {
			$result['cases'][$code] = self::entered($entries[$code] ?? NULL);
		}

		// R114 : seule une case à laquelle toute structure au réel répond reste marquée vide
		foreach(self::OPTIONAL as $code) {
			$result['cases'][$code]['isToFill'] = FALSE;
		}

		$isSplitEmpty = array_all(self::SPLIT, fn($code) => $result['cases'][$code]['value'] === NULL);

		foreach(self::SPLIT as $code) {
			$result['cases'][$code]['isToFill'] = $isSplitEmpty;
		}

		// HK se calcule avant FP, dont elle fait une ligne, mais s'affiche sous elle
		$result['cases'] = array_replace(array_fill_keys(array_keys(self::CASES), NULL), $result['cases']);

		$result['gaps'] = self::getGaps($result);

		return $result;

	}

	/**
	 * FS et FT, dont une seule se remplit (Y7) : quand l'une est saisie manuellement et pas l'autre, l'autre
	 * n'est plus calculée. L'enregistrement retire en plus la saisie de l'autre (EntryLib::saveCase()).
	 */
	private static function clearOpposite(array &$cases): void {

		if($cases['FS']['isManual'] === $cases['FT']['isManual']) {
			return;
		}

		$cases[$cases['FS']['isManual'] ? 'FT' : 'FS'] = self::precomputed(NULL, NULL);

	}

	/**
	 * La case dont la saisie vide celle-ci (Y7), NULL pour une case qui n'en a pas.
	 */
	public static function getOpposite(string $code): ?string {

		return match($code) {
			'FS' => 'FT',
			'FT' => 'FS',
			'2143-'.Form2143_2026Lib::RESULT_PROFIT => '2143-'.Form2143_2026Lib::RESULT_LOSS,
			'2143-'.Form2143_2026Lib::RESULT_LOSS => '2143-'.Form2143_2026Lib::RESULT_PROFIT,
			default => NULL,
		};

	}

	/**
	 * Y7 : saisir FS ou FT vide l'autre, dont le calcul ne se lit donc plus. L'écart d'une saisie se mesure au
	 * résultat signé du calcul, celle de FT comptant comme un déficit, comme XB et XC à la 2151. Un exercice
	 * sans écriture n'a pas de calcul, et l'écart est alors la saisie elle-même.
	 */
	public static function getResultGap(string $code, int $value, ?int $fiscal): int {

		$signed = match($code) {
			'FS', '2143-'.Form2143_2026Lib::RESULT_PROFIT => $value,
			'FT', '2143-'.Form2143_2026Lib::RESULT_LOSS => -$value,
		};

		return abs($signed - (int)$fiscal);

	}

	/**
	 * Les écarts de R78, sans rien corriger :
	 * - `totals` : les totaux saisis manuellement qui ne valent plus la somme de leurs cases (R66) ;
	 * - `parts` : chaque « dont » qui dépasse sa ligne (R63), sa valeur et celle de sa ligne ;
	 * - `compensationCredit` : FM créditrice, ramenée à 0 (Y10), son montant et ses comptes ;
	 * - `replacementIncome` : un produit en 7587 ou en 791, peut-être des indemnités journalières de l'exploitant
	 *   ou des associés à ajouter en HN (2139-NOT-SD, rubrique HN), son montant et ses comptes ;
	 * - `areas` : HC saisie qui ne vaut pas HB + HD + HE + HF, dès qu'une case de la répartition est
	 *   remplie (R74, Y9) ;
	 * - `changed` : les cases et lignes saisies manuellement dont le calcul a changé depuis la saisie
	 *   (R68), dans l'ordre du formulaire, avec leur valeur saisie, pour la carte en tête (planche,
	 *   section 3 A).
	 */
	public static function getGaps(array $result): array {

		$gaps = [
			'totals' => [],
			'parts' => [],
			'compensationCredit' => $result['compensationCredit'],
			'replacementIncome' => $result['replacementIncome'],
			'areas' => [],
			'changed' => [],
		];

		foreach(self::TOTALS as $code) {

			$case = $result['cases'][$code];

			if(
				$case['isManual'] and
				$case['value'] !== $case['computed']
			) {
				$gaps['totals'][$code] = $case;
			}

		}

		$gaps['parts'] = self::getPartsGaps(self::PARTS, array_map(fn($case) => $case['value'], $result['cases']));

		$hc = $result['cases']['HC']['value'];
		$areas = array_sum(array_map(fn($code) => (int)$result['cases'][$code]['value'], ['HB', ...self::SPLIT]));

		if(
			$hc !== NULL and
			array_any(self::SPLIT, fn($code) => $result['cases'][$code]['value'] !== NULL) and
			(int)$hc !== $areas
		) {
			$gaps['areas'] = ['HC' => (int)$hc, 'sum' => $areas];
		}

		foreach($result['cases'] as $code => $case) {

			if($case['changed'] !== NULL) {
				$gaps['changed'][] = ['code' => $code, 'key' => NULL, 'value' => $case['value'], 'associate' => new Associate()] + $case['changed'];
			}

		}

		foreach(array_keys(self::PRECOMPUTED_LINES) as $group) {

			foreach($result['lines'][$group] as $line) {

				if($line['changed'] !== NULL) {
					$gaps['changed'][] = ['code' => $group, 'key' => $line['key'], 'value' => $line['value'], 'associate' => new Associate()] + $line['changed'];
				}

			}

		}

		return $gaps;

	}

	/**
	 * Les « dont » positifs qui dépassent leur ligne (R63, R78), par code : un « dont » négatif, comme un
	 * report à nouveau débiteur, ne dit rien de trop. Une ligne vide vaut zéro.
	 *
	 * @param array $parts Chaque « dont » avec le code de sa ligne
	 * @param array $values La valeur de chaque case, par code, toutes les cases du feuillet présentes
	 * @param array $counts Les codes qui portent un effectif et non un montant, que l'écart ne lit pas en euros
	 */
	public static function getPartsGaps(array $parts, array $values, array $counts = []): array {

		$gaps = [];

		foreach($parts as $part => $line) {

			$value = $values[$part];
			$lineValue = (int)$values[$line];

			if(
				$value !== NULL and
				$value > 0 and
				$value > $lineValue
			) {
				$gaps[$part] = ['value' => (int)$value, 'line' => $line, 'lineValue' => $lineValue, 'isAmount' => (in_array((string)$part, $counts, TRUE) === FALSE)];
			}

		}

		return $gaps;

	}

	/**
	 * Les cases dont la valeur peut changer quand celle-ci est saisie : elle-même, les totaux qui
	 * l'additionnent, HM qui reprend HL (R64, R65), et les deux autres cases de la répartition de la
	 * superficie, dont la marque suit la sienne (R114). Une case à renseigner de l'incrément 1 n'entre
	 * dans aucune somme de la section B. C'est ce que renvoie l'enregistrement d'une case.
	 */
	public static function getDependents(string $code): array {

		if(self::getNature($code) === NULL) {
			return [$code];
		}

		$dependents = array_merge([$code], ($code === 'HL') ? ['HM'] : [], in_array($code, self::SPLIT, TRUE) ? self::SPLIT : [], self::TOTALS);

		return array_values(array_intersect(array_keys(self::CASES), $dependents));

	}

	/**
	 * Les cases que font varier les lignes d'un groupe : la case du groupe et ce qui en dépend. Le cadre C
	 * fait HK et la ligne pré-calculée de FP (R58, R59), donc FP aussi, et HN par sa ligne fixe (R65).
	 */
	public static function getLineDependents(string $group): array {

		if($group === self::PROVISIONS) {
			return array_values(array_unique(array_merge(self::getDependents('HK'), self::getDependents(self::REINTEGRATIONS), self::getDependents('HN'))));
		}

		return self::getDependents($group);

	}

	/**
	 * La ligne pré-calculée d'un groupe sous sa clé, NULL quand elle ne s'affiche pas (ni calcul ni saisie).
	 */
	public static function getPrecomputedLine(array $result, string $group, string $key): ?array {

		foreach($result['lines'][$group] as $line) {
			if($line['key'] === $key) {
				return $line;
			}
		}

		return NULL;

	}

	/**
	 * Une case qu'une saisie a changée, pour ne redessiner qu'elle. Sa saisie se compare sans son auteur, parce que
	 * chaque calcul le recharge en un élément neuf, que `!==` ne reconnaît pas ; la date de la saisie suffit à dire
	 * qu'elle a changé.
	 */
	public static function isChanged(?array $before, ?array $after): bool {

		$comparable = fn(?array $case) => ($case === NULL or $case['entry'] === NULL) ? $case : ['entry' => array_diff_key($case['entry'], ['updatedBy' => TRUE])] + $case;

		return $comparable($before) !== $comparable($after);

	}

	/**
	 * Des cases saisies hors de la section B, sous la forme de ses cases : les cases à renseigner de
	 * l'incrément 1, devenues saisissables (V7).
	 */
	public static function getEntries(array $codes, array $entries): array {

		$cases = [];

		foreach($codes as $code) {
			$cases[$code] = self::entered($entries[$code] ?? NULL);
		}

		return $cases;

	}

	/**
	 * Les cases pré-calculées hors de la section B, depuis leur valeur calculée (Form2139_2026Lib::PRECOMPUTED).
	 */
	public static function getPrecomputedEntries(array $computed, array $entries): array {

		$cases = [];

		foreach($computed as $code => $value) {
			$cases[$code] = self::precomputed($value, $entries[$code] ?? NULL);
		}

		return $cases;

	}

	/**
	 * La nature d'une case de la section B, NULL pour une case qui n'en est pas.
	 */
	public static function getNature(string $code): ?string {
		return self::CASES[$code] ?? NULL;
	}

	/**
	 * Les lignes d'un groupe, de la 2139 ou du cadre C du 2033-D : les pré-calculées d'abord, dans l'ordre de
	 * PRECOMPUTED_LINES ou de Result2033Lib::LINES, puis les lignes libres dans l'ordre où elles ont été saisies. Une
	 * ligne pré-calculée sans montant ni saisie manuelle ne s'affiche pas : elle ne compose rien.
	 *
	 * @param array $precomputed Pour chaque clé de ligne pré-calculée, sa valeur calculée
	 * @param bool $isIncomplete Les lignes des plus-values et moins-values ne comptent que les cessions classées (R62)
	 * @param bool $isIndividual L'exercice est celui d'une entreprise individuelle, seule à avoir un compte de l'exploitant
	 */
	public static function getLines(string $group, array $precomputed, array $lines, bool $isIncomplete, bool $isIndividual): array {

		$entered = [];

		foreach($lines as $line) {
			if($line['key'] !== NULL) {
				$entered[$line['key']] = $line;
			}
		}

		$result = [];

		foreach((self::PRECOMPUTED_LINES + Result2033Lib::LINES)[$group] as $key) {

			$entry = $entered[$key] ?? NULL;

			// Une société n'a pas de compte de l'exploitant, donc pas de ligne à corriger, même saisie à la
			// main quand la structure était encore une entreprise individuelle
			if($key === self::OPERATOR_DEBIT and $isIndividual === FALSE) {
				continue;
			}

			if(in_array($key, self::ENTERED_LINES, TRUE)) {
				$case = self::entered($entry);
			} else {

				$case = self::precomputed($precomputed[$key] ?? NULL, $entry);

				if(
					$case['computed'] === NULL and
					$case['isManual'] === FALSE
				) {
					continue;
				}

			}

			$result[] = [
				'id' => ($entry === NULL) ? NULL : $entry['id'],
				'key' => $key,
				'label' => NULL,
				'isIncomplete' => ($isIncomplete and in_array($key, [self::LONG_LOSS, self::LONG_GAIN], TRUE)),
			] + $case;

		}

		return array_merge($result, self::getFreeLines($lines));

	}

	/**
	 * Les lignes libres d'un groupe, celles qui portent un libellé et pas de clé, dans l'ordre où elles ont été saisies.
	 */
	public static function getFreeLines(array $lines): array {

		$free = [];

		foreach($lines as $line) {

			if($line['key'] === NULL) {
				$free[] = [
					'id' => $line['id'],
					'key' => NULL,
					'label' => $line['label'],
					'isIncomplete' => FALSE,
				] + self::entered($line);
			}

		}

		return $free;

	}

	/**
	 * La somme des lignes d'un groupe, NULL quand il n'en a aucune : un groupe sans ligne reste à
	 * renseigner, il ne vaut pas zéro (R70, CL-89). Une ligne fixe restée vide n'en est pas une.
	 */
	private static function sumLines(array $lines): ?int {

		$lines = array_filter($lines, fn($line) => $line['value'] !== NULL);

		if($lines === []) {
			return NULL;
		}

		return array_sum(array_map(fn($line) => (int)$line['value'], $lines));

	}

	/**
	 * La somme signée des valeurs de ces cases, une case vide comptant pour zéro.
	 */
	private static function sum(array $cases, array $signs): int {

		$sum = 0;

		foreach($signs as $code => $sign) {
			$sum += $sign * (int)$cases[$code]['value'];
		}

		return $sum;

	}

	private static function copied(?int $computed): array {

		return [
			'nature' => self::COPIED,
			'computed' => $computed,
			'value' => $computed,
			'isManual' => FALSE,
			'isToFill' => FALSE,
			'changed' => NULL,
			'entry' => NULL,
		];

	}

	/**
	 * La TVA collectée, GA de la 2139 et 374 de la 2033 (R75). Sans déclarations qui couvrent l'exercice, elle
	 * ne se calcule pas : elle reste à renseigner comme une case saisie, et sa saisie ne remplace aucun calcul.
	 */
	public static function getCollectedVatEntry(?int $computed, ?array $entry): array {

		$case = self::precomputed($computed, $entry);
		$case['isManual'] = ($case['isManual'] and $computed !== NULL);
		$case['isToFill'] = ($case['value'] === NULL);

		return $case;

	}

	/**
	 * Une case pré-calculée, saisie manuellement ou non. Le calcul a changé depuis la saisie quand la
	 * valeur calculée gardée n'est plus celle d'aujourd'hui (R68) : la valeur saisie reste.
	 */
	private static function precomputed(?int $computed, ?array $entry): array {

		if($entry === NULL) {

			return [
				'nature' => self::PRECOMPUTED,
				'computed' => $computed,
				'value' => $computed,
				'isManual' => FALSE,
				'isToFill' => FALSE,
				'changed' => NULL,
				'entry' => NULL,
			];

		}

		return [
			'nature' => self::PRECOMPUTED,
			'computed' => $computed,
			'value' => $entry['value'],
			'isManual' => TRUE,
			'isToFill' => FALSE,
			'changed' => ($entry['computed'] !== $computed) ? ['from' => $entry['computed'], 'to' => $computed] : NULL,
			'entry' => $entry,
		];

	}

	/**
	 * Une case saisie : vide tant que personne ne l'a remplie (R70).
	 */
	private static function entered(?array $entry): array {

		return [
			'nature' => self::ENTRY,
			'computed' => NULL,
			'value' => $entry['value'] ?? NULL,
			'isManual' => FALSE,
			'isToFill' => (($entry['value'] ?? NULL) === NULL),
			'changed' => NULL,
			'entry' => $entry,
		];

	}

	/**
	 * Une charge en amendes et pénalités, peut-être à réintégrer en FP ou en WK, son montant et ses comptes, ou rien
	 * quand leurs comptes ne portent pas ensemble un solde débiteur.
	 */
	public static function getPenalties(array $balances, bool $isAgriculturalPlan): array {

		$penalties = self::getAccounts($balances, $isAgriculturalPlan ? self::PENALTIES_ACCOUNTS_AGRICULTURAL_PLAN : self::PENALTIES_ACCOUNTS_GENERAL_PLAN);
		$amount = (int)round(array_sum($penalties));

		return ($amount > 0) ? ['amount' => $amount, 'accounts' => $penalties] : [];

	}

	/**
	 * Les comptes de l'exercice qui commencent par l'un de ces préfixes, avec leur solde, sans les
	 * comptes soldés.
	 */
	private static function getAccounts(array $balances, array $prefixes): array {

		$accounts = [];

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			foreach($prefixes as $prefix) {

				if(
					str_starts_with($accountLabel, $prefix) and
					round($balance, 2) !== 0.0
				) {
					$accounts[$accountLabel] = $balance;
					break;
				}

			}

		}

		return $accounts;

	}

}
?>
