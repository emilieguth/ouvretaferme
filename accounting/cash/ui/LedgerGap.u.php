<?php
namespace cash;

/**
 * L'écart entre les cahiers et leur compte au grand livre (`LedgerGapLib`), sur la page du cahier : la rangée « Solde »
 * dit le problème et porte « Corriger », qui ouvre un panneau d'une cause par rang, chacune avec, quand ils existent,
 * ce qui la montre et le geste qui la corrige (décidé le 2026-12-16).
 */
class LedgerGapUi {

	/**
	 * La rangée « Solde » quand le compte du cahier ne tombe pas sur ses cahiers : chaque cahier du compte avec son solde,
	 * celui du cahier ouvert en tête, puis ce que le compte indique. Le solde du jour reste écrit dessous quand la
	 * comparaison en laisse une part de côté.
	 */
	public function getItem(Register $eRegister, array $comparison): string {

		$money = fn(float $amount) => \util\TextUi::money($amount);

		$parts = ['<span class="util-record-lead">'.$money($comparison['registers'][$eRegister['id']]).'</span> '.s("sur le {register}", ['register' => self::getRegisterName($eRegister)])];

		foreach($comparison['cRegister'] as $eRegisterAccount) {

			if($eRegisterAccount->is($eRegister) === FALSE) {
				$parts[] = s("{amount} sur le {register}", ['amount' => $money($comparison['registers'][$eRegisterAccount['id']]), 'register' => self::getRegisterName($eRegisterAccount)]);
			}

		}

		$values = ['account' => encode($eRegister['accountNumber']), 'total' => $money($comparison['register']), 'journal' => $money($comparison['journal'])];

		if($comparison['isShared']) {
			$value = implode(' + ', $parts).($comparison['cRegister']->count() === 2
				? s(", tous deux sur le compte {account}, soit {total} en cahier de caisse.", $values)
				: s(", tous sur le compte {account}, soit {total} en cahier de caisse.", $values));
		} else {
			$value = $parts[0].'.';
		}

		$value .= ' '.s("Le compte {account} en comptabilité indique {journal}.", $values);

		if(round($eRegister['balance'] - $comparison['registers'][$eRegister['id']], 2) !== 0.0) {
			$value .= '<div class="util-annotation util-annotation-below">'.s("Le solde du cahier est aujourd'hui de {balance}, avec les opérations qui attendent leur import en comptabilité ou qui suivent le {date}.", ['balance' => $money($eRegister['balance']), 'date' => \util\DateUi::numeric($comparison['date'], \util\DateUi::DATE)]).'</div>';
		}

		$action = '<a href="'.\structure\StructureUi::urlConnected('/cash/register:ledger').'&id='.$eRegister['id'].'" class="btn btn-primary btn-sm">'.s("Corriger").'</a>';

		return \main\DesignUi::getRecordItem(s("Solde"), $value, $action, 'util-record-item-todo util-record-item-action-below');

	}

	/**
	 * Le panneau de « Corriger » : une cause par rang, avec un bouton vers ce qui la montre en comptabilité ou dans le
	 * cahier, puis vers le geste qui la corrige, quand ils existent. `UNEXPLAINED` n'a aucun bouton.
	 * Sans cause, le cahier n'a pas ou plus d'écart avec son compte, et `$comparison` vaut NULL quand rien ne se compare
	 * (`LedgerGapLib::getByRegister()`).
	 */
	public function getPanel(\structure\Structure $eStructure, Register $eRegister, ?array $comparison, array $causes, \financialYear\FinancialYear $eFinancialYear, \journal\JournalCode $eJournalCodeBilan): \Panel {

		$isShared = ($comparison !== NULL and $comparison['isShared']);

		$title = $isShared
			? s("Le solde du compte {account}", ['account' => encode($eRegister['accountNumber'])])
			: s("Le solde du {register}", ['register' => self::getRegisterName($eRegister)]);

		if($causes === []) {

			return new \Panel(
				id: 'panel-cash-ledger',
				title: $title,
				body: '<p>'.s("Aucun écart à corriger entre votre cahier de caisse et votre comptabilité.").'</p>'
			);

		}

		$h = '';

		if($isShared) {

			$names = [];

			foreach($comparison['cRegister'] as $eRegisterAccount) {
				$names[] = s("n°{id} {method}", ['id' => $eRegisterAccount['id'], 'method' => encode($eRegisterAccount['paymentMethod']['name'])]);
			}

			$last = array_pop($names);
			$values = ['registers' => implode(', ', $names), 'last' => $last, 'account' => encode($eRegister['accountNumber'])];

			$h .= '<div class="util-block-info">'.(count($names) === 1
				? s("Vos cahiers {registers} et {last} sont tous les deux paramétrés sur le compte {account}.", $values)
				: s("Vos cahiers {registers} et {last} sont tous paramétrés sur le compte {account}.", $values)).'</div>';

		}

		$rows = '';

		foreach($causes as $cause) {
			$rows .= \main\DesignUi::getRow('div', '<div>'.$this->getCauseText($eRegister, $comparison, $cause).'</div><div>'.$this->getCauseAction($eStructure, $eRegister, $comparison, $cause, $eFinancialYear, $eJournalCodeBilan).'</div>');
		}

		$h .= \main\DesignUi::getRows($rows);

		return new \Panel(
			id: 'panel-cash-ledger',
			title: $title,
			body: $h
		);

	}

	protected function getCauseText(Register $eRegister, array $comparison, array $cause): string {

		$values = [
			'amount' => '<b>'.\util\TextUi::money(abs($cause['amount'])).'</b>',
			'account' => encode($eRegister['accountNumber']),
		];

		$date = fn(string $date) => \util\DateUi::numeric($date, \util\DateUi::DATE);

		return match($cause['type']) {

			LedgerGapLib::OPENING_CLOSED => ($cause['amount'] > 0)
				? s("{amount} étaient dans votre caisse le {date} mais sont absents de votre comptabilité de {year}.", $values + ['date' => $date($cause['date']), 'year' => \financialYear\FinancialYearUi::getYear($cause['eFinancialYear'])])
				: s("{amount} figurent dans votre comptabilité de {year} mais n'étaient pas dans votre caisse le {date}.", $values + ['date' => $date($cause['date']), 'year' => \financialYear\FinancialYearUi::getYear($cause['eFinancialYear'])]),

			LedgerGapLib::OPENING_OTHER_ACCOUNT => s("{amount} figurent dans les à-nouveaux du compte {other}. Aucun cahier n'est paramétré sur ce compte.", $values + ['other' => encode($cause['accountLabel'])]),

			LedgerGapLib::OPENING_OMITTED => s("Il manque dans votre comptabilité {year} {amount} {what} {when}.", $values + [
				'year' => \financialYear\FinancialYearUi::getYear($cause['eFinancialYear']),
				'what' => self::getOmittedWhat($cause),
				'when' => ($cause['first'] === $cause['last'])
					? s("le {date}", ['date' => $date($cause['first'])])
					: s("entre le {first} et le {last}", ['first' => $date($cause['first']), 'last' => $date($cause['last'])]),
			]),

			LedgerGapLib::OPENING_MISSING => s("{amount} étaient dans votre caisse le {date}, et les à-nouveaux du compte {account} ne les reprennent pas.", $values + ['date' => $date($cause['date'])]),

			LedgerGapLib::OPENING_DIFFERENT => s("{amount} d'écart le {date} entre votre caisse, qui contenait {register}, et les à-nouveaux du compte {account}, qui indiquent {journal}.", $values + ['date' => $date($cause['date']), 'register' => \util\TextUi::money($cause['register']), 'journal' => \util\TextUi::money($cause['journal'])]),

			LedgerGapLib::INITIAL => $cause['eRegister']->empty()
				? s("{amount} de solde initial, datés du {date} dans vos cahiers, sont absents de votre comptabilité.", $values + ['date' => $date($cause['date'])])
				: s("{amount} de solde initial, datés du {date} dans le {register}, sont absents de votre comptabilité.", $values + ['date' => $date($cause['date']), 'register' => self::getRegisterName($cause['eRegister'])]),

			LedgerGapLib::CHANGED => (count($cause['hashes']) === 1)
				? s("{amount} d'écart viennent d'une écriture importée du cahier, modifiée ensuite en comptabilité.", $values)
				: s("{amount} d'écart viennent de {value} écritures importées des cahiers, modifiées ensuite en comptabilité.", $values + ['value' => count($cause['hashes'])]),

			LedgerGapLib::DELETED => s("{amount} d'opérations importées du cahier n'ont plus d'écriture en comptabilité.", $values),

			LedgerGapLib::ELSEWHERE => s("{amount} d'opérations importées du cahier ont leur écriture sur un autre compte que le {account}.", $values),

			LedgerGapLib::MANUAL => ($cause['number'] === 1)
				? s("{amount} viennent d'une écriture du compte {account} qu'aucun cahier n'a écrite.", $values)
				: s("{amount} viennent de {value} écritures du compte {account} qu'aucun cahier n'a écrites.", $values + ['value' => $cause['number']]),

			LedgerGapLib::BANK => ($cause['number'] === 1)
				? s("{amount} viennent d'une opération bancaire rapprochée sur le compte {account}.", $values)
				: s("{amount} viennent de {value} opérations bancaires rapprochées sur le compte {account}.", $values + ['value' => $cause['number']]),

			LedgerGapLib::OUTSIDE => s("{amount} viennent d'écritures du compte {account} dont l'opération de cahier est datée hors de cette période.", $values),

			LedgerGapLib::UNEXPLAINED => s("{amount} d'écart restent sans cause relevée.", $values),

		};

	}

	/**
	 * Le geste qui existe déjà pour chaque cause, vide quand il n'y en a pas ou que le lecteur ne peut pas le jouer.
	 */
	protected function getCauseAction(\structure\Structure $eStructure, Register $eRegister, array $comparison, array $cause, \financialYear\FinancialYear $eFinancialYear, \journal\JournalCode $eJournalCodeBilan): string {

		// Ce qui montre la cause en contour, le geste qui la corrige en plein
		$button = fn(string $url, string $label) => '<a href="'.$url.'" class="btn btn-primary btn-sm">'.$label.'</a>';
		$buttonView = fn(string $url, string $label) => '<a href="'.$url.'" class="btn btn-outline-primary btn-sm">'.$label.'</a>';
		$amount = \util\TextUi::money(abs($cause['amount']));

		// L'écriture de correction (`LedgerGapLib::getCorrection()`), dans le formulaire du journal
		$urlCorrection = \structure\StructureUi::urlConnected('/journal/operation:create').'&cashLedger='.$eRegister['id'].'&cashLedgerCause='.$cause['type'];
		$correction = $cause['acceptCorrection'];

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);
		$urlLedger = $urlJournal.'/grand-livre?accountLabel='.$comparison['accountLabel'];

		switch($cause['type']) {

			case LedgerGapLib::OPENING_OTHER_ACCOUNT :

				$h = $buttonView($urlJournal.'/grand-livre?accountLabel='.$cause['accountLabel'], s("Voir le compte"));

				if($correction) {
					$h .= ' '.$button($urlCorrection.'&cashLedgerAccount='.$cause['accountLabel'], s("Passer {amount} sur le compte {account}", ['amount' => $amount, 'account' => encode($eRegister['accountNumber'])]));
				}

				if($comparison['isShared'] === FALSE and $eRegister->canWrite()) {
					$h .= ' '.$button(\structure\StructureUi::urlConnected('/cash/register:update').'&id='.$eRegister['id'], s("Passer le cahier sur le compte {short}", ['short' => encode(self::getShortAccount($cause['accountLabel']))]));
				}

				return $h;

			case LedgerGapLib::OPENING_OMITTED :

				$h = $cause['eRegister']->empty() ? '' : $buttonView(\structure\StructureUi::urlCash($cause['eRegister'], $eStructure).'&month='.substr($cause['last'], 0, 7), s("Voir les opérations"));

				if($correction) {
					$h .= ($h === '' ? '' : ' ').$button($urlCorrection, s("Ajouter {amount} à votre comptabilité", ['amount' => $amount]));
				}

				return $h;

			// Le cahier au mois de son solde du premier jour, et le compte dans l'exercice clos qui ne le porte pas
			case LedgerGapLib::OPENING_CLOSED :

				$h = $buttonView(\structure\StructureUi::urlCash($eRegister, $eStructure).'&month='.substr($cause['date'], 0, 7), s("Voir le cahier"));

				if($cause['eFinancialYear']->notEmpty()) {
					$h .= ' '.$buttonView(\structure\StructureUi::urlJournal($eStructure, $cause['eFinancialYear']).'/grand-livre?accountLabel='.$comparison['accountLabel'], s("Voir le compte"));
				}

				if($correction) {
					$h .= ' '.$button($urlCorrection, s("Ajouter {amount} à votre comptabilité", ['amount' => $amount]));
				}

				return $h;

			// Le compte d'un cahier ne reçoit de la saisie qu'un report à nouveau, dans un journal de bilan (`Operation::accountLabel.register`)
			case LedgerGapLib::OPENING_MISSING :

				if($eJournalCodeBilan->empty() or $eStructure->canManageAccounting() === FALSE) {
					return '';
				}

				$amount = abs($cause['amount']);
				$url = \structure\StructureUi::urlConnected('/journal/operation:create').'&financialYear='.$eFinancialYear['id'].'&journalCode='.$eJournalCodeBilan['id'].'&date='.$cause['date'].'&account='.urlencode($eRegister['accountNumber']).'&accountLabel='.urlencode($comparison['accountLabel']).'&type='.(($cause['amount'] > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT).'&amount='.$amount.'&amountIncludingVAT='.$amount.'&vatRate=0&description='.urlencode(s("Report à nouveau du cahier de caisse"));

				return $button($url, s("Saisir le report à nouveau"));

			case LedgerGapLib::OPENING_DIFFERENT :
			case LedgerGapLib::INITIAL :

				if($cause['eRegisterInitial']->empty()) {
					return '';
				}

				return $button(\structure\StructureUi::urlConnected('/cash/cash:updateInitial').'&id='.$cause['eRegisterInitial']['id'], s("Corriger le solde initial"));

			case LedgerGapLib::CHANGED :
			case LedgerGapLib::ELSEWHERE :

				if(count($cause['hashes']) === 1) {
					return $buttonView($urlJournal.'/livre-journal?hash='.$cause['hashes'][0], s("Voir l'écriture"));
				}

				return $buttonView($urlLedger, s("Voir les écritures"));

			case LedgerGapLib::DELETED :

				if($cause['eCash']->empty()) {
					return '';
				}

				return $buttonView(\structure\StructureUi::urlCash($cause['eCash']['register'], $eStructure).'&id='.$cause['eCash']['id'], s("Voir l'opération"));

			case LedgerGapLib::MANUAL :
			case LedgerGapLib::BANK :
			case LedgerGapLib::OUTSIDE :
				return $buttonView($urlLedger, s("Voir les écritures"));

			default :
				return '';

		}

	}

	/**
	 * La tête du formulaire de l'écriture de correction : l'origine des espèces au choix, qui recharge le formulaire, puis
	 * ce que l'écriture fait et ce qu'elle laisse.
	 */
	public function getCorrectionHeader(\util\FormUi $form, array $correction): string {

		$money = fn(float $amount) => \util\TextUi::money($amount);
		$date = \util\DateUi::numeric($correction['date'], \util\DateUi::DATE);
		$year = $correction['eFinancialYearPrevious']->empty() ? NULL : \financialYear\FinancialYearUi::getYear($correction['eFinancialYearPrevious']);

		$h = '';

		if($correction['origins'] !== []) {

			$labels = [
				LedgerGapLib::ORIGIN_SALE => ($year === NULL) ? s("Des ventes absentes de la comptabilité") : s("Des ventes absentes de la comptabilité {year}", ['year' => $year]),
				LedgerGapLib::ORIGIN_CONTRIBUTION => ($correction['contributionClass'] === \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS) ? s("L'apport d'un associé") : s("L'apport de l'exploitant"),
				LedgerGapLib::ORIGIN_OTHER => s("Une autre origine"),
			];

			$values = [];

			foreach($correction['origins'] as $origin) {
				$values[$origin] = $labels[$origin];
			}

			$url = \structure\StructureUi::urlConnected('/journal/operation:create').'&cashLedger='.$correction['eRegister']['id'].'&cashLedgerCause='.$correction['type'];

			$h .= $form->group(
				s("D'où viennent ces {amount} ?", ['amount' => $money($correction['amount'])]),
				$form->radios('cashLedgerOrigin', $values, $correction['origin'], ['required' => TRUE, 'onchange' => 'new Ajax.Navigation().url(\''.$url.'&cashLedgerOrigin=\' + event.target.value).fetch();']),
				['data-wrapper' => 'cashLedgerOrigin']
			);

		}

		$consequences = [];

		if($year !== NULL and $correction['date'] === $correction['eFinancialYear']['startDate']) {
			$text = s("<b>Le {date}</b>, parce que votre comptabilité de {year} est terminée.", ['date' => $date, 'year' => $year]);
		} else {
			$text = s("<b>Le {date}</b>, premier jour que vos écritures validées et vos déclarations de TVA laissent ouvert.", ['date' => $date]);
		}

		// Seules les opérations omises ont une date réelle : le solde du premier jour n'en a pas, un virement entre deux
		// comptes de caisse n'en demande pas
		if($correction['type'] === LedgerGapLib::OPENING_OMITTED) {
			$text .= ' '.s("Ajoutez au libellé la date réelle.");
		}

		$consequences[] = ['icon' => 'calendar-check', 'text' => $text];

		if($correction['origin'] === LedgerGapLib::ORIGIN_SALE and $correction['hasVatSale']) {

			if($correction['hasVat']) {
				$consequences[] = ['icon' => 'percent', 'text' => s("<b>Saisissez le taux de TVA</b> de ces ventes, puis leur montant TTC de {amount}, et le montant hors taxe suit.", ['amount' => $money($correction['amount'])])];
				$consequences = [...$consequences, ...$this->getCorrectionVat($correction, $money)];
			} else {
				$consequences[] = ['icon' => 'exclamation-triangle', 'text' => s("<b>La TVA de ces ventes reste due</b> pour {year}, l'année de la vente. Vous ne la saisissez pas dans cette écriture.", ['year' => $year])];
			}

		}

		if($correction['origin'] === LedgerGapLib::ORIGIN_CONTRIBUTION and $correction['contributionClass'] === \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS) {
			$consequences[] = ['icon' => 'person', 'text' => s("<b>Choisissez le compte de l'associé</b> qui a apporté ces espèces.")];
		}

		$consequences[] = ['icon' => 'pencil', 'text' => s("<b>L'écriture reste modifiable</b> jusqu'à sa validation. Supprimer une de ses lignes supprime les autres.")];

		$h .= '<div class="mb-2">'.\main\DesignUi::getWeigh('info', 'journal-check', NULL, NULL, $consequences, [s("Votre cahier ne change pas.")], NULL).'</div>';

		return $h;

	}

	/**
	 * La TVA d'une vente omise, due à la date de la vente : la ligne des insuffisances que le formulaire de la structure
	 * préremplit (`vat\VatLib::getCashLedgerSaleTax()`), et la note que la notice y attache. Celle de la CA3 dit la
	 * nature de l'erreur, la déclaration qu'elle touche et le calcul du complément ; celle de la CA12A est obligatoire,
	 * celle de la CA12 facultative.
	 *
	 * @return list<array{icon: string, text: string}>
	 */
	protected function getCorrectionVat(array $correction, \Closure $money): array {

		$line = match($correction['vatCerfa']) {
			\vat\Declaration::CA3 => '5B',
			\vat\Declaration::CA12 => 'AD',
			\vat\Declaration::CA12A => '4B',
			NULL => NULL,
		};

		$date = \util\DateUi::numeric($correction['date'], \util\DateUi::DATE);
		$year = $correction['eFinancialYearPrevious']->empty() ? NULL : \financialYear\FinancialYearUi::getYear($correction['eFinancialYearPrevious']);

		if($line === NULL) {
			$text = s("<b>Déclarez cette TVA</b> sur la ligne des insuffisances de la déclaration qui couvre le {date}, hors des ventes de la période.", ['date' => $date]);
		} else {
			$text = s("<b>Vous retrouvez cette TVA en ligne {line}</b> de la déclaration qui couvre le {date}, préremplie hors des ventes de la période.", ['line' => $line, 'date' => $date]);
		}

		// La nature de l'erreur, la période de chaque déclaration qu'elle touche et le calcul du complément (notice
		// 3310-CA3-SD 2026, ligne 5B ; notice 3517-AGR-SD 2025, ligne 4B). Un solde du premier jour n'a pas de date de vente : la structure complète sa période, comme
		// elle complète les montants de l'écriture une fois son taux saisi
		$amount = $money(abs($correction['amount']));
		$periods = $this->getCorrectionPeriods($correction);

		if($correction['omittedFrom'] === NULL) {
			$nature = s("Ventes de {amount} TTC présentes dans la caisse au {date}, sans date de vente connue. Elles relèvent de la déclaration de TVA de …, qui les a omises.", ['amount' => $amount, 'date' => \util\DateUi::numeric($correction['eFinancialYear']['startDate'], \util\DateUi::DATE)]);
			$complete = s("de la période et des montants de l'écriture");
		} else {

			$sold = ($correction['omittedFrom'] === $correction['omittedTo']) ?
				s("encaissées le {day}", ['day' => \util\DateUi::numeric($correction['omittedFrom'], \util\DateUi::DATE)]) :
				s("encaissées du {from} au {to}", ['from' => \util\DateUi::numeric($correction['omittedFrom'], \util\DateUi::DATE), 'to' => \util\DateUi::numeric($correction['omittedTo'], \util\DateUi::DATE)]);

			if($periods === []) {
				$nature = s("Ventes de {amount} TTC {sold}. Elles relèvent de la déclaration de TVA de …, qui les a omises.", ['amount' => $amount, 'sold' => $sold]);
				$complete = s("de la période et des montants de l'écriture");
			} else {
				$nature = s("Ventes de {amount} TTC {sold} et omises de {periods}.", ['amount' => $amount, 'sold' => $sold, 'periods' => $this->getCorrectionPeriodList($periods)]);
				$complete = s("des montants de l'écriture");
			}

		}

		$note = $nature.' '.s("Le complément de TVA porte sur une base hors taxe de … €, au taux de … %, soit … € de TVA.");

		$noteText = match($correction['vatCerfa']) {
			\vat\Declaration::CA12 => s("<b>Vous pouvez y joindre une note</b>, par exemple ce texte, à compléter {complete} :", ['complete' => $complete]),
			default => s("<b>Joignez-y la note que la notice demande</b>, qui dit la nature de l'erreur, la déclaration concernée et le calcul du complément, par exemple ce texte, à compléter {complete} :", ['complete' => $complete]),
		};

		return [
			['icon' => 'exclamation-triangle', 'text' => $text],
			['icon' => 'chat-left-text', 'text' => $noteText.'<br/><i>'.encode($note).'</i>'],
		];

	}

	/**
	 * Les déclarations que touchent des opérations omises, nommées par leur période selon la fréquence de TVA de
	 * l'exercice des ventes : le mois, le trimestre ou l'année. Aucune sans dates de vente, ni sans réglages de TVA.
	 *
	 * @return list<string>
	 */
	protected function getCorrectionPeriods(array $correction): array {

		$eFinancialYear = $correction['eFinancialYearPrevious'];

		if($correction['omittedMonths'] === [] or $correction['vatCerfaSale'] === NULL) {
			return [];
		}

		if($eFinancialYear['vatFrequency'] === \financialYear\FinancialYear::ANNUALLY) {
			return [s("la {cerfa} de {year}", ['cerfa' => \vat\DeclarationUi::p('cerfa')->values[$correction['vatCerfaSale']], 'year' => \financialYear\FinancialYearUi::getYear($eFinancialYear)])];
		}

		$periods = [];

		foreach($correction['omittedMonths'] as $month) {

			$year = mb_substr($month, 0, 4);
			$number = (int)mb_substr($month, 5, 2);

			$periods[] = match($eFinancialYear['vatFrequency']) {
				\financialYear\FinancialYear::MONTHLY => s("la déclaration de {month} {year}", ['month' => \util\DateUi::getMonthName($number), 'year' => $year]),
				\financialYear\FinancialYear::QUARTERLY => match((int)ceil($number / 3)) {
					1 => s("la déclaration du 1er trimestre {year}", ['year' => $year]),
					2 => s("la déclaration du 2e trimestre {year}", ['year' => $year]),
					3 => s("la déclaration du 3e trimestre {year}", ['year' => $year]),
					4 => s("la déclaration du 4e trimestre {year}", ['year' => $year]),
				},
			};

		}

		return array_values(array_unique($periods));

	}

	/** « la déclaration de novembre 2025 et de la déclaration de décembre 2025 », chaque période après « de ». */
	protected function getCorrectionPeriodList(array $periods): string {

		$last = array_pop($periods);

		return ($periods === []) ? $last : implode(s(", de "), $periods).s(" et de ").$last;

	}

	/** Le libellé prérempli de l'écriture de correction, que la structure complète de la date réelle. */
	public static function getCorrectionDescription(array $correction): string {

		if($correction['type'] === LedgerGapLib::OPENING_OTHER_ACCOUNT) {
			return s("Virement des espèces du compte {account}", ['account' => $correction['otherAccountLabel']]);
		}

		$year = $correction['eFinancialYearPrevious']->empty() ? '' : \financialYear\FinancialYearUi::getYear($correction['eFinancialYearPrevious']);
		$isCash = ($correction['eRegisterOrigin']['paymentMethod']['fqn'] === \payment\MethodLib::CASH);
		$isOwner = ($correction['contributionClass'] !== \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS);

		return match($correction['origin']) {
			LedgerGapLib::ORIGIN_SALE => match($correction['eRegisterOrigin']['paymentMethod']['fqn']) {
				\payment\MethodLib::CASH => s("Ventes en espèces de {year}", ['year' => $year]),
				\payment\MethodLib::CHECK => s("Chèques reçus en {year}", ['year' => $year]),
				default => s("Ventes de {year}", ['year' => $year]),
			},
			LedgerGapLib::ORIGIN_CONTRIBUTION => $isOwner
				? ($isCash ? s("Apport en espèces de l'exploitant") : s("Apport de l'exploitant"))
				: ($isCash ? s("Apport en espèces d'un associé") : s("Apport d'un associé")),
			LedgerGapLib::ORIGIN_OTHER => s("Correction du solde du {register}", ['register' => self::getRegisterName($correction['eRegisterOrigin'])]),
		};

	}

	/** Ce que sont les opérations omises, d'après le mode du cahier quand elles n'en viennent que d'un. */
	protected static function getOmittedWhat(array $cause): string {

		if($cause['amount'] < 0) {
			return s("de sorties de caisse");
		}

		if($cause['eRegister']->empty()) {
			return s("d'opérations de vos cahiers");
		}

		return match($cause['eRegister']['paymentMethod']['fqn']) {
			\payment\MethodLib::CHECK => s("de chèques reçus"),
			\payment\MethodLib::CASH => s("d'espèces reçues"),
			default => s("d'opérations du {register}", ['register' => self::getRegisterName($cause['eRegister'])]),
		};

	}

	/** « cahier n°1 Espèces », pour une phrase. */
	public static function getRegisterName(Register $eRegister): string {

		$eRegister->expects([
			'paymentMethod' => ['name']
		]);

		return s("cahier n°{id} {method}", ['id' => $eRegister['id'], 'method' => encode($eRegister['paymentMethod']['name'])]);

	}

	/** Le numéro d'un compte sans les zéros qui le complètent, comme un cahier le prend (53110000 devient 5311). */
	protected static function getShortAccount(string $accountLabel): string {
		return rtrim($accountLabel, '0');
	}

}
?>
