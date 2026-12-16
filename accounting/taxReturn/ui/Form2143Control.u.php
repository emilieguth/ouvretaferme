<?php
namespace taxReturn;

/**
 * Les contrôles de la 2143 (ControlLib::getForm2143()), dans les decks de la 2139 : ce qui change est le feuillet
 * et la case où chacun mène, et la phrase des contrôles qui nomment une case. Une case s'y écrit comme sur
 * l'imprimé, sans le préfixe que portent les codes doublés (TaxReturnUi::getCode()).
 */
class Form2143ControlUi extends ControlUi {

	protected function getAnchor(array $control): array {

		return match($control['code']) {
			'excess' => ['m', '#tax-return-excess'],
			'unpriced', 'undated', 'disposals', 'disposalNature', 'disposalDeferred', 'disposalStartReal', 'disposalIndemnityDeposited' => ['v', '#tax-return-disposals2152'],
			'priceIncrease', 'cowsReduction', 'cowsCeiling', 'cowsClosed', 'cowsDeduction', 'titleProvisions' => $this->getCaseAnchor($control['case'], $control['key']),
			'subsidiaryMissing' => ['f', '#tax-return-subsidiaries'],
			'associate', 'associateSiren', 'associateSirenMissing', 'sharesProfitShare', 'sharesCapitalShare', 'sharesGaec', 'sharesYoungFarmerExcess' => ['d', '#tax-return-associates'],
			'sharesResult', 'sharesCompensation', 'sharesCorporateTax' => ['d', '#tax-return-shares'],
			'generalExpenses', 'travelExpenses' => ['d', '#tax-return-general-expenses'],
			default => parent::getAnchor($control),
		};

	}

	protected function getCaseAnchor(string $case, ?string $key): array {

		if(array_key_exists($case, ShareLib::CODES)) {
			return ['d', '#tax-return-shares'];
		}

		if(array_key_exists($case, Form2143_2026Lib::DECLARATION)) {
			return ['d', '#tax-return-case-'.Declaration2143Ui::getBodyCode($case)];
		}

		// Une case du 2149 mène à sa ligne, qui porte l'ancre de sa dernière case
		foreach(Form2143_2026Lib::PROVISIONS as $codes) {
			if(in_array($case, $codes, TRUE)) {
				return ['p', '#tax-return-case-'.$codes[3]];
			}
		}

		// Une échéance de la 2150, calculée ou saisie, mène à sa ligne, qui porte seule l'ancre. Les saisies suivent
		// l'ordre des lignes, une par ligne au cadre A, deux au cadre B
		$entries = array_combine(Form2143_2026Lib::RECEIVABLES, array_chunk(Form2143_2026Lib::RECEIVABLES_ENTRIES, 1)) + array_combine(Form2143_2026Lib::DEBTS, array_chunk(Form2143_2026Lib::DEBTS_ENTRIES, 2));

		foreach($entries as $line => $codes) {

			if(array_key_exists($line, Form2143_2026Lib::RECEIVABLES_FIXED)) {
				$codes = array_merge($codes, Form2143_2026Lib::RECEIVABLES_FIXED[$line]);
			}

			if(in_array($case, $codes, TRUE)) {
				return ['e', '#tax-return-case-'.$line];
			}

		}

		// La section V de la 2151 et le cadre II de la 2151-bis se redessinent chacun en un tableau, qui porte seul l'ancre
		$code = TaxReturnUi::getCode($case);

		if(in_array($code, array_merge(array_keys(Form2143_2026Lib::RESULT_DEDUCTIONS), Form2143_2026Lib::RESULT_DEDUCTIONS), TRUE)) {
			return ['s', '#tax-return-deductions2151'];
		}

		if(in_array($code, array_merge(array_keys(Form2143_2026Lib::RESULT_PROVISIONS), Form2143_2026Lib::RESULT_PROVISIONS, [Form2143_2026Lib::RESULT_PROVISIONS_DOTATIONS, Form2143_2026Lib::RESULT_PROVISIONS_RECOVERIES]), TRUE)) {
			return ['u', '#tax-return-provisions2151'];
		}

		// Une case d'amortissement est la seconde colonne de la ligne de sa case brute, qui porte seule l'ancre
		$gross = array_search($case, Form2143_2026Lib::DEPRECIATIONS, TRUE);

		return [
			match(new Form2143Ui()->getSheet($case)) {
				'2144' => 'a',
				'2145' => 'l',
				'2146' => 'b',
				'2146-bis' => 'r',
				'2147' => 'i',
				'2148' => 'm',
				'2149' => 'p',
				'2150' => 'e',
				'2151' => 's',
				'2151-bis' => 'u',
				'2151-ter' => 't',
			},
			'#tax-return-case-'.(($gross === FALSE) ? $case : $gross)
		];

	}

	protected function getWhere(array $control): string {

		return match($control['code']) {
			'balance' => ($control['case'] === NULL) ? s("Comptes non classés") : s("2145, total général du passif (EB)"),
			'balanceRounding' => s("2145, total général du passif (EB)"),
			'cashAccounting', 'cashAccountingUnclosed' => s("2144 et 2145, cases BZ et DT"),
			'unclassified', 'bondPremium', 'corporateTax' => s("Comptes non classés"),
			'register' => s("Registre des immobilisations"),
			'excess' => s("2148, amortissements dérogatoires"),
			'result' => s("2151, cases XB et XC"),
			'siret' => s("2143-SD, cadre A"),
			'unpriced', 'undated', 'disposals', 'disposalNature', 'disposalDeferred', 'disposalStartReal', 'disposalIndemnityDeposited' => s("2152, plus et moins-values"),
			'subsidiaryMissing' => s("2154, filiales et participations"),
			'associate', 'associateSiren', 'associateSirenMissing', 'sharesYoungFarmerExcess' => s("2143-SD, fiche de l'associé"),
			'sharesProfitShare', 'sharesCapitalShare', 'sharesGaec' => s("2143-SD, fiches des associés"),
			'sharesResult', 'sharesCompensation', 'sharesCorporateTax' => s("2143-SD, cadre C"),
			'declarationTotals' => s("2143-SD, cadre B"),
			'declarationParts' => s("2143-SD, cadre B, ligne 7"),
			'generalExpenses', 'travelExpenses' => s("2143-SD, cadre D"),
			'toFill' => ($control['case'] === Form2143_2026Lib::DETAILS_SPLIT[0]) ?
				s("2151-ter, cases UU, UW et UX") :
				$this->getCaseWhere($control['case'], $control['key']),
			default => $this->getCaseWhere($control['case'], $control['key']),
		};

	}

	public function getCaseWhere(string $case, ?string $key): string {

		if(array_key_exists($case, ShareLib::CODES)) {
			return s("2143-SD, cadre C");
		}

		if(array_key_exists($case, Form2143_2026Lib::DECLARATION)) {
			return new Declaration2143Ui()->getCaseWhere($case);
		}

		// Une saisie que le Cerfa ne code pas se situe par la case de sa cellule quand elle en a une, sinon par son
		// cadre : son propre code n'est pas sur l'imprimé, et on n'en invente pas
		$receivablesEntries = array_combine(Form2143_2026Lib::RECEIVABLES, Form2143_2026Lib::RECEIVABLES_ENTRIES);

		foreach(Form2143_2026Lib::RECEIVABLES_FIXED as $line => [, $long]) {
			if($receivablesEntries[$line] === $case) {
				return s("2150, case {value}", $long);
			}
		}

		if(in_array($case, Form2143_2026Lib::RECEIVABLES_ENTRIES, TRUE)) {
			return s("2150, cadre A");
		}

		if(in_array($case, Form2143_2026Lib::DEBTS_ENTRIES, TRUE)) {
			return s("2150, cadre B");
		}

		if(in_array($case, Form2143_2026Lib::FIXED_ASSETS_TRANSFERS, TRUE)) {
			return s("2147, cadre B");
		}

		if(in_array($case, Form2143_2026Lib::TEXTS, TRUE)) {
			return s("2146-bis, renvoi (13)");
		}

		return s("{sheet}, case {case}", ['sheet' => new Form2143Ui()->getSheet($case), 'case' => TaxReturnUi::getCode($case)]);

	}

	public function getCaseLabel(string $case, ?string $key): string {

		if(array_key_exists($case, ShareLib::CODES)) {
			return new ShareUi()->getLabel($case);
		}

		if(array_key_exists($case, Form2143_2026Lib::DECLARATION)) {
			return new Declaration2143Ui()->getCaseLabel($case);
		}

		return new Form2143Ui()->getCaseLabel($case);

	}

	protected function getText(array $control, array $descriptions): string {

		$gap = $control['gap'];

		return match($control['code']) {
			'result' => s("Aucun résultat n'est déclaré, ni bénéfice en XB ni déficit en XC."),
			'cropAdvances' => s("Des variations d'avances aux cultures (comptes 3114 ou 3115) sont passées au compte 603 sur cet exercice, et comptées en GA. La 2146 les attend en production stockée, case FT, au compte 7135. Extournez ces écritures, puis passez-les de nouveau au compte 7135."),
			'titleProvisions' => $this->getTitleProvisionText($control['key'], $gap),
			'disposalIndemnityDeposited' => s("L'indemnité du sinistre de {description}, survenu le {lossDate}, a été accordée par l'assureur le {date}. La liasse déposée de l'exercice de la sortie porte déjà une cession pour ce bien, alors que la cession entière se constate à l'accord. Elle figure donc dans cette liasse, et la liasse de l'exercice de la sortie est à rectifier pour ne plus porter que la valeur nette du bien.", [
				'description' => encode($gap['description']),
				'date' => \util\DateUi::numeric($gap['date'], \util\DateUi::DATE),
				'lossDate' => \util\DateUi::numeric($gap['lossDate'], \util\DateUi::DATE),
			]),
			'compensationCredit' => p(
				"Le solde du compte {accounts} est créditeur. Une réintégration ne peut pas être négative, WB est donc portée à 0. Vérifiez les écritures de ce compte.",
				"Le solde des comptes {accounts}, pris ensemble, est créditeur. Une réintégration ne peut pas être négative, WB est donc portée à 0. Vérifiez les écritures de ces comptes.",
				count($gap['accounts']),
				['accounts' => $this->getAccounts(array_keys($gap['accounts']), $descriptions)]
			),
			'replacementIncome' => p(
				"{amount} de produits sont enregistrés sur le compte {accounts}. S'il s'agit d'indemnités journalières ou d'autres revenus de remplacement, ils s'ajoutent en SB.",
				"{amount} de produits sont enregistrés sur les comptes {accounts}. S'il s'agit d'indemnités journalières ou d'autres revenus de remplacement, ils s'ajoutent en SB.",
				count($gap['accounts']),
				['accounts' => $this->getAccounts(array_keys($gap['accounts']), $descriptions), 'amount' => \util\TextUi::money($gap['amount'], precision: 0)]
			),
			'subsidiaryMissing' => p(
				"Le compte de titres {accounts} a un solde et aucune filiale n'est saisie. Si la structure détient au moins 10 % du capital d'une société, déclarez-la à la 2154.",
				"Les comptes de titres {accounts} ont un solde et aucune filiale n'est saisie. Si la structure détient au moins 10 % du capital d'une société, déclarez-la à la 2154.",
				count($gap),
				['accounts' => $this->getAccounts(array_keys($gap), $descriptions)]
			),
			'sales' => s("Des ventes ou des rabais sont restés aux comptes 701 ou 709 et n'entrent dans aucune case de FC à FL. Ils sont comptés dans FR, qui ne se retrouve donc pas en additionnant les cases affichées. Ventilez-les entre 7011 et 7014."),
			'bondPremium' => p(
				"Un solde reste au compte {accounts}. Les primes de remboursement des emprunts n'ont aucune case au 2144. Demandez à votre service des impôts des entreprises où les déclarer.",
				"Un solde reste aux comptes {accounts}. Les primes de remboursement des emprunts n'ont aucune case au 2144. Demandez à votre service des impôts des entreprises où les déclarer.",
				count($gap),
				['accounts' => $this->getAccounts(array_keys($gap), $descriptions)]
			),
			'corporateTax' => p(
				"Un solde reste au compte {accounts}, alors que l'exercice est à l'impôt sur le revenu. Ce compte n'a aucune case sur la 2143, et le bilan de la liasse ne peut pas s'équilibrer.",
				"Un solde reste aux comptes {accounts}, alors que l'exercice est à l'impôt sur le revenu. Ces comptes n'ont aucune case sur la 2143, et le bilan de la liasse ne peut pas s'équilibrer.",
				count($gap),
				['accounts' => $this->getAccounts(array_keys($gap), $descriptions)]
			),
			'bare' => $this->getBareText($control['case'], $gap),
			'liaison' => p(
				"Un solde reste au compte de liaison {accounts}, compté en DR avec les autres dettes financières. Un compte de liaison se solde avant les comptes annuels.",
				"Un solde reste aux comptes de liaison {accounts}, compté en DR avec les autres dettes financières. Un compte de liaison se solde avant les comptes annuels.",
				count($gap),
				['accounts' => $this->getList(array_map(strval(...), array_keys($gap)))]
			),
			'parts' => s("{part} ({value}) dépasse {line} ({lineValue}), dont elle n'est qu'une partie.", [
				'part' => TaxReturnUi::getCode($control['case']),
				'value' => \util\TextUi::money($gap['value'], precision: 0),
				'line' => TaxReturnUi::getCode($gap['line']),
				'lineValue' => \util\TextUi::money($gap['lineValue'], precision: 0),
			]),
			'breedingPurchases' => p(
				"Des achats d'animaux reproducteurs sont saisis au compte {accounts} et comptés en GB avec les achats d'animaux du stock. Ce n'est juste que si les animaux reproducteurs sont suivis selon la méthode simplifiée, leur variation d'inventaire allant alors en FS. Sinon, un animal reproducteur acheté s'immobilise au compte 241.",
				"Des achats d'animaux reproducteurs sont saisis aux comptes {accounts} et comptés en GB avec les achats d'animaux du stock. Ce n'est juste que si les animaux reproducteurs sont suivis selon la méthode simplifiée, leur variation d'inventaire allant alors en FS. Sinon, un animal reproducteur acheté s'immobilise au compte 241.",
				count($gap),
				['accounts' => $this->getAccounts(array_keys($gap), $descriptions)]
			),
			'cashAccounting' => s("Vous tenez cette comptabilité en trésorerie, vos créances et vos dettes ne seront donc constatées qu'à la clôture. D'ici là, les cases des clients (BZ), des fournisseurs (DT) et des autres créances et dettes ne sont pas justes, et la liasse ne se dépose pas."),
			'cashAccountingUnclosed' => s("Vous tenez cette comptabilité en trésorerie et l'exercice n'est pas clos. Avant de déposer, saisissez vos créances et vos dettes à la date de clôture, sans lesquelles les cases des clients (BZ), des fournisseurs (DT) et des autres créances et dettes ne sont pas justes."),
			'breedingUnpriced' => p(
				"La cession de {assets} n'a pas de prix au registre des immobilisations. Elle reste comptée en GZ et en GL, mais pas dans HP ni dans HQ, qui détaillent les cessions d'animaux reproducteurs. Saisissez son prix sur sa fiche.",
				"Les cessions de {assets} n'ont pas de prix au registre des immobilisations. Elles restent comptées en GZ et en GL, mais pas dans HP ni dans HQ, qui détaillent les cessions d'animaux reproducteurs. Saisissez leur prix sur leurs fiches.",
				count($gap),
				['assets' => $this->getList(array_map(fn(array $disposal) => encode($disposal['description']), $gap))]
			),
			'breedingShort' => s("Le registre des immobilisations donne {registry} en {case} pour les cessions d'animaux reproducteurs, mais {from} n'en compte que {moved} dans l'exercice. Le produit ou la charge de la cession est passé sur un autre compte ou un autre exercice, et seuls {moved} sont déplacés vers {to}.", [
				'registry' => \util\TextUi::money($gap['registry'], precision: 0),
				'case' => $control['case'],
				'from' => Form2143_2026Lib::TRANSFERS[$control['case']][0],
				'moved' => \util\TextUi::money($gap['moved'], precision: 0),
				'to' => Form2143_2026Lib::TRANSFERS[$control['case']][1],
			]),
			'exportExceeds' => s("L'exportation en {export} ({value}) dépasse le total des ventes en {case} ({total}), et la colonne France devient négative.", [
				'export' => TaxReturnUi::getCode(($control['case'] === Form2143_2026Lib::SALES_TOTAL[0]) ? Form2143_2026Lib::SALES_TOTAL[2] : Form2143_2026Lib::SALES[$control['case']][1]),
				'value' => \util\TextUi::money($gap['export'], precision: 0),
				'case' => $control['case'],
				'total' => \util\TextUi::money($gap['total'], precision: 0),
			]),
			'fixedAssetsExceeds' => match($gap['type']) {
				'revaluation' => s("La réévaluation saisie sur la ligne « {line} » ({value}) dépasse les acquisitions de l'exercice dont elle se retire ({available}), et la case {case} devient négative.", [
					'line' => new Form2143Ui()->getLineLabel($control['case']),
					'value' => \util\TextUi::money($gap['entered'], precision: 0),
					'available' => \util\TextUi::money($gap['available'], precision: 0),
					'case' => $control['case'],
				]),
				'transfer' => s("Le virement saisi sur la ligne « {line} » ({value}) dépasse les sorties de l'exercice dont il se retire ({available}), et la case {case} devient négative.", [
					'line' => new Form2143Ui()->getLineLabel($control['case']),
					'value' => \util\TextUi::money($gap['entered'], precision: 0),
					'available' => \util\TextUi::money($gap['available'], precision: 0),
					'case' => $control['case'],
				]),
			},
			'fixedAssetsClosing' => s("La valeur brute de la ligne « {line} » à la fin de l'exercice ({fixedAssets}) diffère de celle du bilan actif, en {gross} ({balanceSheet}). Le 2147 compte toute la comptabilité, alors que le bilan déclare l'activité annexe à part.", [
				'line' => new Form2143Ui()->getLineLabel($control['case']),
				'fixedAssets' => \util\TextUi::money($gap['fixedAssets'], precision: 0),
				'gross' => $gap['gross'],
				'balanceSheet' => \util\TextUi::money($gap['balanceSheet'], precision: 0),
			]),
			'amortizationsClosing' => s("Les amortissements de la case {case} du bilan actif ({balanceSheet}) diffèrent de la fin d'exercice des lignes du 2148 qui s'y reportent ({amortizations}). Le 2148 compte toute la comptabilité, alors que le bilan déclare l'activité annexe à part, et un compte 28 sans case au bilan fait aussi l'écart.", [
				'case' => $control['case'],
				'amortizations' => \util\TextUi::money($gap['amortizations'], precision: 0),
				'balanceSheet' => \util\TextUi::money($gap['balanceSheet'], precision: 0),
			]),
			'penalties' => $this->getPenaltiesText($gap, $descriptions, 'WK'),
			'amortizationUnmatched' => s("L'amortissement de la ligne « {line} » à la fin de l'exercice diffère de {value} de celui du début, augmenté des dotations et diminué des sorties et reprises. Un virement d'un compte d'amortissement à un autre, ou une correction passée sans dotation, n'a aucune colonne au cadre A du 2148, et la différence s'explique dans l'annexe.", [
				'line' => new Form2143Ui()->getLineLabel($control['case']),
				'value' => \util\TextUi::money(abs($gap), precision: 0),
			]),
			'improvementsAmortized' => p(
				"Le compte {accounts} a un solde ou des écritures, alors que les améliorations du fonds ne s'amortissent pas. Il est compté en {case} avec les amortissements des autres immobilisations corporelles.",
				"Les comptes {accounts} ont un solde ou des écritures, alors que les améliorations du fonds ne s'amortissent pas. Ils sont comptés en {case} avec les amortissements des autres immobilisations corporelles.",
				count($gap),
				['accounts' => $this->getAccounts($gap, $descriptions), 'case' => TaxReturnUi::getCode($control['case'])]
			),
			'unpriced' => p(
				"{value} cession du registre n'a pas de prix de cession, sa plus-value ou sa moins-value n'est donc pas calculée au 2152.",
				"{value} cessions du registre n'ont pas de prix de cession, leur plus-value ou leur moins-value n'est donc pas calculée au 2152.",
				$gap
			),
			'undated' => p(
				"{value} cession du registre n'a ni date d'acquisition ni date de mise en service. Sa durée de détention ne se calcule pas, et sa plus-value ou sa moins-value n'est donc pas qualifiée au 2152.",
				"{value} cessions du registre n'ont ni date d'acquisition ni date de mise en service. Leur durée de détention ne se calcule pas, et leur plus-value ou leur moins-value n'est donc pas qualifiée au 2152.",
				$gap
			),
			'disposals' => p(
				"{value} cession de l'exercice, au compte {accounts}, n'a pas de fiche au registre des immobilisations, sa plus-value ou sa moins-value n'est donc pas calculée au 2152.",
				"{value} cessions de l'exercice, au compte {accounts}, n'ont pas de fiche au registre des immobilisations, leur plus-value ou leur moins-value n'est donc pas calculée au 2152.",
				$gap['count'],
				['accounts' => $this->getList($gap['accounts'])]
			),
			'priceIncrease' => p(
				"Une provision pour hausse des prix est écrite au compte {accounts}, alors que l'article 72 C du code général des impôts l'interdit aux exploitants agricoles. Elle figure au 2149 telle qu'elle est écrite, avec les autres provisions réglementées.",
				"Une provision pour hausse des prix est écrite aux comptes {accounts}, alors que l'article 72 C du code général des impôts l'interdit aux exploitants agricoles. Elle figure au 2149 telle qu'elle est écrite, avec les autres provisions réglementées.",
				count($gap),
				['accounts' => $this->getList($gap)]
			),
			'provisionsExceeds' => s("Les provisions saisies se retirent de la ligne « {line} », mais elles dépassent le solde de ses comptes ({value} contre {available}), et la case {case} devient négative. Une provision s'écrit en comptabilité avant de se déclarer.", [
				'line' => new Form2143Ui()->getLineLabel($control['case']),
				'value' => \util\TextUi::money($gap['entered'], precision: 0),
				'available' => \util\TextUi::money($gap['available'], precision: 0),
				'case' => $control['case'],
			]),
			'debtsExceeds' => ($gap['covered'] === 0) ?
				s("Les parts saisies au-delà d'un an de la ligne « {line} » dépassent son montant brut ({value} contre {gross}), et sa part à un an au plus devient négative.", [
					'line' => new Form2143Ui()->getLineLabel($control['case']),
					'value' => \util\TextUi::money($gap['beyond'], precision: 0),
					'gross' => \util\TextUi::money($gap['gross'], precision: 0),
				]) :
				s("Les parts saisies au-delà d'un an de la ligne « {line} » dépassent ce que ses fiches d'emprunt ne couvrent pas ({value} contre {uncovered}). Elles répartissent seulement ce reste, la part des fiches étant déjà comptée.", [
					'line' => new Form2143Ui()->getLineLabel($control['case']),
					'value' => \util\TextUi::money($gap['beyond'], precision: 0),
					'uncovered' => \util\TextUi::money($gap['gross'] - $gap['covered'], precision: 0),
				]),
			'loanExceeds' => s("Les emprunts rattachés au compte {account} doivent encore {remaining} à la clôture d'après leur tableau d'amortissement, plus que le solde du compte ({balance}). Il manque un remboursement en comptabilité, ou le tableau est à revoir.", [
				'account' => encode($gap['account']),
				'remaining' => \util\TextUi::money($gap['remaining'], precision: 0),
				'balance' => \util\TextUi::money($gap['balance'], precision: 0),
			]),
			'debtsBeyondGap' => s("Les dettes à plus d'un an font {computed} à la 2150 et {entered} au bilan, où leur part a été saisie. Revoyez les échéances de la 2150 ou la saisie du bilan.", [
				'computed' => \util\TextUi::money($gap['computed'], precision: 0),
				'entered' => \util\TextUi::money($gap['entered'], precision: 0),
			]),
			'longGainExceeds' => ($gap['gain'] === NULL) ?
				s("Des plus-values sont imputées en WU ou WV ou exonérées en A2, pour {parts}, alors que le 2152 ne dégage aucune plus-value nette à long terme. Revoyez ces cases, qui se déduisent quand même du résultat fiscal en XA.", [
					'parts' => \util\TextUi::money($gap['parts'], precision: 0),
				]) :
				s("Les plus-values imputées en WU et WV et exonérées en A2 font {parts}, plus que la plus-value nette à long terme du 2152 ({gain}). Revoyez ces cases, qui rendent WT négative.", [
					'parts' => \util\TextUi::money($gap['parts'], precision: 0),
					'gain' => \util\TextUi::money($gap['gain'], precision: 0),
				]),
			'exceptionalExceeds' => s("La déduction exceptionnelle en faveur de l'investissement saisie en A5 ({value}) dépasse WZ ({line}), dont elle n'est qu'une partie.", [
				'value' => \util\TextUi::money((int)$gap['value'], precision: 0),
				'line' => \util\TextUi::money((int)$gap['line'], precision: 0),
			]),
			'provisionsNature' => s("Écrivez la nature de la provision de {value} saisie ligne {case}.", [
				'case' => $gap['line'],
				'value' => \util\TextUi::money((int)$gap['value'], precision: 0),
			]),
			'detailsOthers' => s("En {case}, les comptes que la 2151-ter ne détaille pas sont créditeurs de {value}. Vérifiez les comptes de {total} au détail du 2146.", [
				'case' => TaxReturnUi::getCode($control['case']),
				'value' => \util\TextUi::money(-$gap['value'], precision: 0),
				'total' => $gap['total'],
			]),
			'detailsWorkforce' => s("Les {label} ({value}) dépassent l'effectif moyen du personnel UR ({line}), dont ils ne sont qu'une partie.", [
				'label' => match($control['case']) {
					Form2143_2026Lib::DETAILS_WORKFORCE_PARTS[0] => s("apprentis"),
					Form2143_2026Lib::DETAILS_WORKFORCE_PARTS[1] => s("handicapés"),
				},
				'value' => new ResultUi()->getValue($control['case'], $gap['value']),
				'line' => new ResultUi()->getValue(Form2143_2026Lib::DETAILS_WORKFORCE, $gap['line']),
			]),
			'declarationParts' => s("Le « dont {label} » saisi à {value} dépasse les {total} ({line}), dont il n'est qu'une partie.", [
				'label' => match($control['case']) {
					Form2143_2026Lib::DECLARATION_LONG_EXEMPT_151 => s("art. 151 septies A"),
					Form2143_2026Lib::DECLARATION_SHORT_EXEMPT_151 => s("art. 151 septies, 151 septies A et 238 quindecies"),
				},
				'total' => match($control['case']) {
					Form2143_2026Lib::DECLARATION_LONG_EXEMPT_151 => s("plus-values à long terme exonérées"),
					Form2143_2026Lib::DECLARATION_SHORT_EXEMPT_151 => s("plus-values à court terme exonérées"),
				},
				'value' => \util\TextUi::money($gap['value'], precision: 0),
				'line' => \util\TextUi::money($gap['line'], precision: 0),
			]),
			'detailsAreas' => s("La superficie totale UT ({total}) ne vaut pas la somme de UU, UV, UW et UX ({sum}).", [
				'total' => new ResultUi()->getValue(Form2143_2026Lib::DETAILS_AREA_TOTAL, $gap['total']),
				'sum' => new ResultUi()->getValue(Form2143_2026Lib::DETAILS_AREA_TOTAL, $gap['sum']),
			]),
			'declarationTotals' => s("{label} est saisi manuellement à {value}, alors que le calcul donne {computed}.", [
				'label' => match($control['case']) {
					Form2143_2026Lib::DECLARATION_TOTAL_PROFIT => s("Le total de la colonne 1 du 2143-SD"),
					Form2143_2026Lib::DECLARATION_TOTAL_LOSS => s("Le total de la colonne 2 du 2143-SD"),
					Form2143_2026Lib::DECLARATION_PROFIT => s("Le bénéfice g du 2143-SD"),
					Form2143_2026Lib::DECLARATION_LOSS => s("Le déficit h du 2143-SD"),
				},
				'value' => \util\TextUi::money((int)$gap['value'], precision: 0),
				'computed' => \util\TextUi::money((int)$gap['computed'], precision: 0),
			]),
			'travelExpenses' => s("Les voyages et missions des comptes 6251 et 6256 ({travels}) et les frais de réception du compte 6257 ({receptions}) dépassent ensemble le seuil de {threshold}. La part de ces voyages et missions qui relève de réceptions se reporte dans la case des frais de réception du cadre D.", [
				'travels' => \util\TextUi::money($gap['travels'], precision: 0),
				'receptions' => \util\TextUi::money($gap['receptions'], precision: 0),
				'threshold' => \util\TextUi::money($gap['threshold'], precision: 0),
			]),
			'sharesInterest' => s("Les intérêts statutaires des associés font {interests}, et aucune ligne libre n'est saisie en WO. S'ils sont passés en charge, ils se réintègrent en WO sur une ligne libre.", ['interests' => \util\TextUi::money($gap['interests'], precision: 0)]),
			// Le titre du deck dit déjà que la case est à renseigner
			'toFill' => ($control['case'] === Form2143_2026Lib::DETAILS_SPLIT[0]) ?
				s("Répartition de la superficie de l'exploitation") :
				parent::getText($control, $descriptions),
			default => parent::getText($control, $descriptions),
		};

	}

	protected function getCaseValue(string $case, int|string|null $value): string {

		if(array_key_exists($case, Form2143_2026Lib::DECLARATION)) {
			return new Declaration2143Ui()->getValue($case, $value, '0');
		}

		return parent::getCaseValue($case, $value);

	}

	protected function getTitleProvisionText(string $key, array $gap): string {

		$arguments = [
			'register' => \util\TextUi::money($gap['register'], precision: 0),
			'account' => \util\TextUi::money($gap['account'], precision: 0),
		];

		return match($key) {
			FixedAssetLib::PROVISION_DOTATION => s("Les dotations pour dépréciation inscrites sur les fiches des immobilisations financières ({register}) et le compte 6866 ({account}) diffèrent.", $arguments).' '.s("Le 2152 compte la dotation d'un titre dès que sa fiche l'inscrit, le compte de résultat seulement quand la clôture l'écrit. La moins-value à long terme du 2152 et la charge financière de GU se répondront une fois la clôture faite."),
			FixedAssetLib::PROVISION_RECOVERY => s("Les reprises de dépréciation inscrites sur les fiches des immobilisations financières ({register}) et le compte 7866 ({account}) diffèrent.", $arguments).' '.s("Le 2152 compte la reprise d'un titre dès que sa fiche l'inscrit, le compte de résultat seulement quand la clôture l'écrit. La plus-value à long terme du 2152 et le produit financier de GR se répondront une fois la clôture faite."),
		};

	}

	protected function getGeneralExpensesText(string $code, array $gap): string {

		$arguments = [
			'threshold' => \util\TextUi::money($gap['threshold'], precision: 0),
			'value' => \util\TextUi::money($gap['value'], precision: 0),
		];

		return match($code) {
			DeclarationLib::GIFTS => s("Les cadeaux du compte 6234 dépassent le seuil de {threshold}, alors que leur case du cadre D est saisie à {value}.", $arguments),
			DeclarationLib::RECEPTIONS => s("Les frais de réception du compte 6257 dépassent le seuil de {threshold}, alors que leur case du cadre D est saisie à {value}.", $arguments),
		};

	}

	protected function getCompensationText(array $gap): string {

		$arguments = [
			'compensations' => \util\TextUi::money($gap['compensations'], precision: 0),
			'wb' => \util\TextUi::money($gap['fm'], precision: 0),
		];

		if($gap['compensations'] === 0) {
			return s("Les appointements statutaires des associés ne sont pas saisis, alors que WB réintègre {wb}.", $arguments);
		} else if($gap['fm'] === 0) {
			return s("Les appointements statutaires des associés font {compensations}, alors que WB ne réintègre rien.", $arguments);
		} else {
			return s("Les appointements statutaires des associés font {compensations}, alors que WB réintègre {wb}.", $arguments);
		}

	}

	/**
	 * Un compte non subdivisé que la 2143 range sans en connaître la nature (Form2143_2026Lib::BARE).
	 */
	protected function getBareText(string $case, array $accounts): string {

		$arguments = ['accounts' => $this->getList($accounts), 'case' => $case];

		return match($case) {
			'AS' => p(
				"Le compte {accounts} n'est pas ventilé par nature de bien, son solde est donc compté en {case} avec les amortissements des autres immobilisations corporelles. Ventilez-le pour que chaque montant aille à la case de son bien.",
				"Les comptes {accounts} ne sont pas ventilés par nature de bien, leur solde est donc compté en {case} avec les amortissements des autres immobilisations corporelles. Ventilez-les pour que chaque montant aille à la case de son bien.",
				count($accounts),
				$arguments
			),
			'BL', 'BM' => p(
				"Le compte {accounts} ne dit pas la nature de son stock, son solde est donc compté en {case} avec les approvisionnements et marchandises. Ventilez-le pour que les animaux, les végétaux en terre et les produits aillent à leur case.",
				"Les comptes {accounts} ne disent pas la nature de leur stock, leur solde est donc compté en {case} avec les approvisionnements et marchandises. Ventilez-les pour que les animaux, les végétaux en terre et les produits aillent à leur case.",
				count($accounts),
				$arguments
			),
			'BT' => p(
				"Le compte {accounts} ne dit pas le cycle de ses en-cours, son solde est donc compté en {case}, en cycle court. Ventilez-le pour que les en-cours de cycle long aillent en BP.",
				"Les comptes {accounts} ne disent pas le cycle de leurs en-cours, leur solde est donc compté en {case}, en cycle court. Ventilez-les pour que les en-cours de cycle long aillent en BP.",
				count($accounts),
				$arguments
			),
			'GS', 'GW' => p(
				"Le compte {accounts} n'est pas subdivisé, son solde est donc compté en {case} avec les cessions de valeurs mobilières de placement. Ventilez-le pour que la cession d'un autre élément financier n'y soit pas comptée.",
				"Les comptes {accounts} ne sont pas subdivisés, leur solde est donc compté en {case} avec les cessions de valeurs mobilières de placement. Ventilez-les pour que la cession d'un autre élément financier n'y soit pas comptée.",
				count($accounts),
				$arguments
			),
		};

	}

}
?>
