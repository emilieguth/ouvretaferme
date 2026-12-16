<?php
namespace vat;

/**
 * Socle commun aux rendus de formulaire de TVA, millésime par millésime.
 *
 * Pendant de CerfaLib côté calcul : une classe de rendu par formulaire et par millésime, le
 * registre étant dans VatSetting. Ce qui est ici est ce qui ne dépend ni du formulaire ni du
 * millésime — le châssis du formulaire HTML et les gabarits de ligne.
 *
 * Les numéros de case (0207, 4303…) sont les identifiants officiels du CERFA et servent de `name`
 * aux champs : c'est la même clé que celle produite par CerfaLib::compute(). Un champ dont le nom
 * s'écarte de cette clé n'est jamais relu, et son montant n'entre dans aucun total.
 *
 * Les gabarits de ligne portent le nombre de cellules : dans un cadre à cinq colonnes, une ligne à
 * montant seul doit laisser vide la colonne des bases (amountLine) plutôt que d'y ranger son
 * montant. C'est ce qui garde les colonnes alignées d'un bout à l'autre d'un cadre.
 */
abstract class CerfaUi {

	/**
	 * Article 208 de l'annexe II au CGI : la déduction omise se rattrape sur une déclaration déposée avant le
	 * 31 décembre de la deuxième année qui suit celle de l'omission.
	 */
	private const DEDUCTION_DEADLINE_URL = 'https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000043663240';

	private const RECTIFICATION_URL = 'https://bofip.impots.gouv.fr/bofip/2883-PGP.html/identifiant=BOI-TVA-DECLA-20-20-20-10-20150603';

	protected \util\FormUi $form;
	protected array $data;
	protected array $attributes;
	protected array $vatParameters;
	protected \structure\Structure $eStructure;
	protected Declaration $eDeclaration;
	protected bool $isDisabled;

	/**
	 * Les cases que la comptabilité remplit (`VatLib::getCollectedData()`). Une case servie dans un seul cas
	 * (`CerfaLib::SERVED_FIELDS`) n'y paraît que lorsque ce cas se présente. Sans comptabilité, aucune case
	 * n'est pré-remplie.
	 */
	protected array $collectedData = [];

	/**
	 * Millésime de la déclaration et celui qui le précède : plusieurs taxes se déclarent en solde de
	 * l'année passée et en acompte de l'année en cours, et le formulaire imprime les deux années.
	 */
	protected int $year;
	protected int $lastYear;

	public function __construct(protected int $precision = 0) {
		$this->form = new \util\FormUi();
	}

	/**
	 * Identifiant du formulaire HTML, propre à chaque CERFA.
	 */
	abstract protected function getFormId(): string;

	/**
	 * Les cadres du formulaire, dans l'ordre du CERFA.
	 */
	abstract protected function getFrames(): string;

	/**
	 * Un cadre large (accises, douze colonnes) ne tient pas au téléphone : chaque cadre défile dans le sien,
	 * pour que le reste de la déclaration garde la largeur de l'écran.
	 */
	protected function getFrame(string $frame): string {
		return '<div class="util-overflow vat-cerfa-frame">'.$frame.'</div>';
	}

	/**
	 * Classe de calcul du millésime rendu : même nom, suffixé Lib.
	 *
	 * C'est la convention inverse de celle par laquelle VatUi choisit la classe de rendu à partir de
	 * la classe de calcul. Elle sert aux quelques lignes qui impriment un tarif que le formulaire
	 * n'imprime pas : l'écran doit annoncer celui du millésime rendu, sinon il annonce un tarif et le
	 * total en applique un autre.
	 *
	 * @return class-string<CerfaLib>
	 */
	protected function getLibClass(): string {

		return str_replace('Ui', 'Lib', static::class);

	}

	public function getCerfa(\structure\Structure $eStructure, array $data, array $vatParameters, array $computedFields = [], bool $expertMode = FALSE, array $collectedData = [], array $rateTax = ['gaps' => [], 'undeclared' => []], bool $isDeclared = FALSE, array $accountingChanges = [], array $caughtUp = [], Declaration $eDeclarationRefundUnanswered = new Declaration()): string {

		\Asset::js('vat', 'vat-cerfa.js');

		$this->data = $data;
		$this->vatParameters = $vatParameters;
		$this->eStructure = $eStructure;
		$this->year = (int)mb_substr($vatParameters['from'], 0, 4);
		$this->lastYear = $this->year - 1;
		$this->collectedData = $collectedData;

		$this->eDeclaration = $data['eDeclaration'] ?? new Declaration([
			'from' => $vatParameters['from'],
			'to' => $vatParameters['to'],
			'limit' => $vatParameters['limit'],
			'financialYear' => $vatParameters['financialYear'],
			'accountedWithOperations' => FALSE,
			'declaredAt' => NULL,
		]);

		$this->isDisabled = ($this->eDeclaration->acceptUpdate() === FALSE);
		$this->attributes = $this->isDisabled ? ['disabled' => 'disabled'] : [];

		$form = $this->form;

		$h = $this->getStatusNotice();

		// La réponse décide des ventes que la déclaration peut encore régulariser, donc de ses cases
		if($eDeclarationRefundUnanswered->notEmpty()) {
			return $h.$this->getRefundQuestion($eDeclarationRefundUnanswered);
		}

		$h .= $this->getCaughtUpReport($caughtUp);

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/vat/saveCerfa', $eStructure), [
			'id' => $this->getFormId(),
			'class' => 'vat-cerfa-form',
			'data-precision' => $this->precision,
			'data-computed' => join(',', $computedFields),
			'data-expert' => $expertMode ? '1' : '0',
			'data-readonly' => $this->isDisabled ? '1' : '0',
			'data-collected' => json_encode($collectedData, JSON_UNESCAPED_UNICODE),
			'data-compute-url' => \structure\StructureUi::urlConnected('/vat/computeCerfa', $eStructure),
		]);

			$h .= $form->hidden('from', $vatParameters['from']);
			$h .= $form->hidden('to', $vatParameters['to']);

			$h .= $this->getExpertMode($expertMode);
			$h .= $this->getOverridesBlock($isDeclared, $accountingChanges);
			$h .= $this->getExciseOverImputationNotice();
			$h .= $this->getOmissionNotice($collectedData);
			$h .= $this->getRateTaxNotice($collectedData, $rateTax);
			$h .= $this->getUnlinedNotice();
			$h .= $this->getFormNotices($collectedData);

			$h .= '<div class="stick-sm">';
				$h .= $this->getFrames();
			$h .= '</div>';

			$h .= $this->getButtons($eStructure);
			$h .= $this->getDeclareWeigh($eStructure);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le crédit d'accise imputé dépasse ce que le formulaire permet d'imputer.
	 *
	 * Le cadre des accises plafonne la colonne (b) à la TVA due. Au-delà, la TVA nette due tombe à
	 * zéro et le dépassement disparaît : il n'est ni remboursé au titre du reliquat, ni reporté.
	 * {siteName} ne rectifie pas la saisie — la ligne X5 est un report pur de X4 sur les trois
	 * formulaires — mais il ne peut pas laisser passer la perte sans le dire.
	 */
	protected function getExciseOverImputationNotice(): string {

		$excess = (float)($this->data['excise-over-imputation'] ?? 0);

		if($excess <= 0) {
			return '';
		}

		$h = \main\DesignUi::getCallout('warning', s("Le crédit d'accise que vous imputez sur la TVA dépasse de <b>{value}</b> ce que vous pouvez imputer sur cette déclaration. Cet excédent ne sera ni remboursé ni reporté : réduisez les cases X1 à XA d'autant, et demandez le reste en remboursement sur la colonne du reliquat.", [
			'value' => \util\TextUi::money($excess, precision: $this->precision),
		]));

		return $h;

	}

	/**
	 * Les omissions de déduction déclarées au-delà de celles que la comptabilité date d'une période déjà déclarée.
	 * {siteName} ne sait pas dater ce qu'on y ajoute à la main, or l'omission ne se rattrape que sur une
	 * déclaration « déposée avant le 31 décembre de la deuxième année qui suit celle de l'omission » (article 208
	 * de l'annexe II au CGI) : le délai se rappelle, il ne se vérifie pas.
	 */
	protected function getOmissionNotice(array $collectedData): string {

		// La TVA restée aux à-nouveaux que la case déduit (VatLib::getOpeningDeductibleTax()) : la comptabilité la connaît
		$excess = round((float)($this->data['0059'] ?? 0) - (float)($collectedData['0059'] ?? 0) - $this->vatParameters['openingDeductibleTax'], $this->precision);

		if($excess <= 0) {
			return '';
		}

		$class = $this->getLibClass();

		$line = match($class::getType()) {
			Declaration::CA3 => '21',
			Declaration::CA12 => '25',
			Declaration::CA12A => '20',
		};

		$h = \main\DesignUi::getCallout('warning', s("La ligne {line} dépasse de <b>{value}</b> les omissions de déduction que la comptabilité connaît. Une TVA dont la déduction a été omise ne peut figurer que sur une déclaration déposée avant le 31 décembre de la deuxième année qui suit celle de l'omission, et sur une ligne distincte. Au-delà, renseignez-vous auprès de votre service des impôts des entreprises (SIE).", [
			'line' => $line,
			'value' => \util\TextUi::money($excess, precision: $this->precision),
		]));

		return $h;

	}

	/**
	 * Les lignes du taux dont la TVA collectée de la comptabilité s'écarte de la base multipliée par le taux, que la ligne
	 * déclare (`CerfaLib::RATE_TAX_FIELDS`). Un excédent que la déclaration ne porte pas empêche de comptabiliser la
	 * liquidation : l'écriture est à corriger, ou la taxe facturée à déclarer (CGI, art. 283, 3). Un manque se déclare en
	 * base × taux, et l'écart se constate en charge à la liquidation.
	 *
	 * Au livre des recettes, une déclaration ne se comptabilise pas (`Declaration::acceptAccount()`) : l'écran dit l'écart
	 * et ce qu'il faut déclarer, sans blocage ni charge à annoncer.
	 *
	 * @param array $rateTax Les écarts relevés au centime (`VatLib::getRateTaxGaps()`), les montants s'affichant à l'euro
	 */
	protected function getRateTaxNotice(array $collectedData, array $rateTax): string {

		$class = $this->getLibClass();
		$isCashReceipts = $this->eDeclaration['financialYear']->isCashReceipts();

		$sentences = [];

		foreach($rateTax['gaps'] as $field => $gap) {

			$values = [
				'line' => $class::RATE_TAX_FIELDS[$field],
				'value' => \util\TextUi::money(abs($gap), precision: $this->precision),
				'accounted' => \util\TextUi::money($collectedData[$field.'-accounted'], precision: $this->precision),
			];

			if($gap > 0) {
				if(array_key_exists($field, $rateTax['undeclared']) === FALSE) {
					continue;
				}
				if($isCashReceipts) {
					$sentences[] = s("En ligne {line}, la TVA collectée de votre comptabilité dépasse de <b>{value}</b> la base multipliée par le taux. Si c'est une erreur de saisie, corrigez l'écriture. Si vous avez facturé cette taxe, elle reste due, et vous devez déclarer le montant de votre comptabilité, {accounted}, en ligne {line}.", $values);
				} else {
					$sentences[] = s("En ligne {line}, la TVA collectée de votre comptabilité dépasse de <b>{value}</b> la base multipliée par le taux. Si c'est une erreur de saisie, corrigez l'écriture. Si vous avez facturé cette taxe, elle reste due, et vous devez déclarer le montant de votre comptabilité, {accounted}, en ligne {line}. Tant que ni l'un ni l'autre n'est fait, la déclaration ne peut pas être comptabilisée.", $values);
				}
			} else if($isCashReceipts) {
				$sentences[] = s("En ligne {line}, la TVA collectée de votre comptabilité est inférieure de <b>{value}</b> à la base multipliée par le taux. Vous devez déclarer en ligne {line} la base multipliée par le taux. Vérifiez vos écritures de vente à ce taux.", $values);
			} else {
				$sentences[] = s("En ligne {line}, la TVA collectée de votre comptabilité est inférieure de <b>{value}</b> à la base multipliée par le taux. Vous devez déclarer en ligne {line} la base multipliée par le taux, et l'écart sera passé en charge quand la déclaration sera comptabilisée. Vérifiez vos écritures de vente à ce taux.", $values);
			}

		}

		if($sentences === []) {
			return '';
		}

		$h = \main\DesignUi::getCallout('warning', implode('<br/>', $sentences));

		return $h;

	}

	/**
	 * Une opération des lignes A2, B2 ou A3 enregistrée à un taux sans ligne au cadre B ne figure nulle part sur la
	 * déclaration, et A1 la déduit d'un total qui ne la porte pas. {siteName} ne corrige pas A1 d'office : c'est
	 * l'écriture qui est à reprendre, et l'envoi aux impôts le refuse tant qu'elle ne l'est pas (R-96). Un A1 négatif
	 * se signale de même, l'envoi le refusant aussi.
	 */
	protected function getUnlinedNotice(): string {

		$class = $this->getLibClass();

		if($class::SALES_FIELD === '') {
			return '';
		}

		// Une case jamais servie est absente de la déclaration et vaut 0, comme dans CerfaLib::get()
		$sentences = [];

		foreach($class::UNLINED_FIELDS as $field => $nature) {

			$base = (float)($this->data[$field] ?? 0);

			if(round($base) === 0.0) {
				continue;
			}

			$values = [
				'value' => \util\TextUi::money($base, precision: $this->precision),
				'rate' => \util\TextUi::number((float)($this->data[$class::UNLINED_RATE_FIELD] ?? 0)),
			];

			$sentences[] = match($nature) {
				'disposal' => s("Une cession d'immobilisation de <b>{value}</b> est enregistrée en TVA collectée à {rate} % et ne figure sur aucune ligne de la déclaration.", $values),
				'in-kind' => s("Un apport ou un retrait d'immobilisation de <b>{value}</b> est enregistré en TVA collectée à {rate} % et ne figure sur aucune ligne de la déclaration.", $values),
				'intracom' => s("Une acquisition intracommunautaire de <b>{value}</b> est enregistrée en TVA collectée à {rate} % et ne figure sur aucune ligne de la déclaration.", $values),
			};

		}

		// Les ventes à un taux sans ligne expliquent déjà un A1 négatif quand elles en sont la cause, comme au refus
		// de l'envoi (Declaration::edi.a1)
		if($sentences === []) {

			if((float)($this->data[$class::SALES_FIELD] ?? 0) >= 0) {
				return '';
			}

			return \main\DesignUi::getCallout('warning', s("Le montant des ventes et prestations de la ligne A1 est négatif, et la déclaration ne peut pas partir ainsi. Vérifiez les avoirs et les écritures de la période avant de l'envoyer aux impôts."));

		}

		$h = \main\DesignUi::getCallout('warning', implode(' ', $sentences).' '.s("Corrigez l'écriture dans le journal."));

		return $h;

	}

	/**
	 * Les avertissements propres à un formulaire, quand sa notice range une opération sur une ligne que la
	 * comptabilité ne permet pas de distinguer.
	 */
	protected function getFormNotices(array $collectedData): string {

		return '';

	}

	/**
	 * Les pièces que la page a relevées comme de possibles prélèvements (`RawLib::getWithdrawals()`), au centime pour
	 * qu'elles se retrouvent dans le journal, dans une rangée qui court sous la ligne des livraisons à soi-même. Les
	 * textes qui les encadrent sont propres à chaque formulaire, qui ne numérote pas ses lignes de la même façon.
	 */
	protected function getWithdrawalsRow(string $intro, string $text): string {

		$h = '<tr>';
			$h .= '<td colspan="5">';
				$content = $intro;

				$content .= '<div class="util-table util-table-even vat-withdrawals">';

					$content .= '<div class="util-table-head">';
						$content .= '<div>'.s("Date").'</div>';
						$content .= '<div>'.s("Comptes débités / crédités").'</div>';
						$content .= '<div class="text-end">'.s("Montant HT").'</div>';
						$content .= '<div class="text-end">'.s("TVA").'</div>';
					$content .= '</div>';

					foreach($this->vatParameters['withdrawals']['pieces'] as $piece) {

						$content .= '<div class="util-table-row">';
							$content .= '<div>'.\util\DateUi::numeric($piece['date']).'</div>';
							$content .= '<div>'.implode(', ', $piece['debit']).' / '.implode(', ', $piece['credit']).'</div>';
							$content .= '<div class="text-end">'.\util\TextUi::money($piece['amount']).'</div>';
							$content .= '<div class="text-end">'.($piece['vat'] !== 0.0 ? \util\TextUi::money($piece['vat']) : '').'</div>';
						$content .= '</div>';

					}

				$content .= '</div>';

				$content .= $text;

				$h .= \main\DesignUi::getCallout('warning', $content, 'vat-withdrawals-warning');
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Où en est la déclaration : déjà déposée, ou échéance passée.
	 */
	protected function getStatusNotice(): string {

		if($this->eDeclaration->exists() === FALSE) {
			return '';
		}

		if($this->eDeclaration['declaredAt'] !== NULL) {

			if($this->eDeclaration['accountedAt'] !== NULL) {
				return \main\DesignUi::getCallout('info', s("Déclaration faite le {date} et enregistrée en comptabilité le {accountedAt}.", [
					'date' => \util\DateUi::numeric($this->eDeclaration['declaredAt'], \util\DateUi::DATE_HOUR_MINUTE),
					'accountedAt' => \util\DateUi::numeric($this->eDeclaration['accountedAt'], \util\DateUi::DATE_HOUR_MINUTE),
				]));
			}

			return \main\DesignUi::getCallout('info', s("Déclaration faite le {date}.", [
				'date' => \util\DateUi::numeric($this->eDeclaration['declaredAt'], \util\DateUi::DATE_HOUR_MINUTE),
			]));

		}

		$arguments = ['date' => \util\DateUi::numeric($this->eDeclaration['limit']), 'link' => '<a href="http://impots.gouv.fr">'];

		if($this->eDeclaration->isLate()) {
			return \main\DesignUi::getCallout('danger', s("Vous êtes en retard ! La date limite était le <b>{date}</b>. Pensez à effectuer votre déclaration sur <link>impots.gouv.fr</link> puis à enregistrer ce formulaire comme déclaré.", $arguments));
		}

		if($this->eDeclaration->isLimitNear()) {
			return \main\DesignUi::getCallout('todo', s("Pensez à effectuer votre déclaration sur <link>impots.gouv.fr</link> avant le <b>{date}</b> puis à enregistrer ce formulaire comme déclaré.", $arguments));
		}

		return '';

	}

	/**
	 * Mode expert : déverrouille les cases calculées pour que l'utilisateur puisse les écraser.
	 *
	 * Le contrôle automatique est alors désactivé — la déclaration enregistrée est celle saisie,
	 * telle quelle. L'état est conservé sur la déclaration pour qu'on sache, après coup, qu'elle
	 * n'a pas été calculée.
	 */
	protected function getExpertMode(bool $expertMode): string {

		if($this->isDisabled) {
			return '';
		}

		$h = '<div class="vat-cerfa-expert">';

			$h .= $this->form->checkbox('expertMode', '1', [
				'checked' => $expertMode,
				'onclick' => 'VatCerfa.toggleExpert(this)',
				'callbackLabel' => fn($input) => $input.' '.s("Mode expert : corriger moi-même les cases calculées"),
			]);

			if($expertMode) {
				$h .= \main\DesignUi::getCallout('warning', s("Les cases calculées sont déverrouillées : {siteName} ne les recalcule plus et n'en vérifie plus la cohérence. Les montants enregistrés seront exactement ceux que vous saisissez."), 'mt-1');
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Deux signalements de nature différente, que la déclaration peut porter en même temps :
	 *  - le journal a bougé depuis le dernier enregistrement. Détaillé case par case, quel que soit
	 *    le statut : rien n'oblige l'utilisateur à passer sa déclaration en « déclarée » une fois
	 *    déposée, le statut ne dit donc pas si elle est encore en cours ;
	 *  - des cases pré-remplies ont été corrigées à la main. Légitime (ventes réalisées hors de
	 *    {siteName}, régularisation), donc simplement signalé, avec un retour à la valeur comptable
	 *    tant que le formulaire est modifiable.
	 */
	protected function getOverridesBlock(bool $isDeclared, array $accountingChanges): string {

		$h = $this->getAccountingChangesReport($accountingChanges);

		if($isDeclared === FALSE) {
			$h .= $this->getOverridesNotice();
		}

		return $h;

	}

	/**
	 * Déclaration en cours : signalement discret, avec retour possible à la valeur comptable.
	 * Le compteur est tenu à jour par le script au fil de la saisie.
	 */
	private function getOverridesNotice(): string {

		$h = \main\DesignUi::getCallout('info', \main\DesignUi::getActionBar(
			'<div>'.s("<b>{count}</b> case(s) modifiée(s) par rapport à vos écritures.", ['count' => '<span class="vat-cerfa-overrides-count">0</span>']).'</div>',
			($this->isDisabled === FALSE) ? '<a class="btn btn-outline-primary" onclick="VatCerfa.restoreCollected(this)">'.s("Rétablir").'</a>' : ''
		), 'vat-cerfa-overrides hide');

		return $h;

	}

	/**
	 * Le détail de ce que le journal a gagné ou perdu depuis le dernier enregistrement.
	 */
	private function getAccountingChangesReport(array $accountingChanges): string {

		if($accountingChanges === []) {
			return '';
		}

		$h = '<p>'.p("{value} case de cette déclaration ne correspond plus à votre comptabilité.", "{value} cases de cette déclaration ne correspondent plus à votre comptabilité.", count($accountingChanges)).'</p>';

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Ligne").'</th>';
					$h .= '<th class="text-end">'.s("À l'enregistrement").'</th>';
					$h .= '<th class="text-end">'.s("Aujourd'hui").'</th>';
					$h .= '<th class="text-end">'.s("Écart").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($accountingChanges as $change) {

					// Positif : la comptabilité dit désormais plus qu'au moment de l'enregistrement
					$difference = round($change['after'] - $change['before'], 2);

					$h .= '<tr>';
						$h .= '<td><b>'.$change['line'].'</b> '.$change['label'].'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($change['before'], precision: 0).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($change['after'], precision: 0).'</td>';
						$h .= '<td class="text-end">'.($difference > 0 ? '+' : '').\util\TextUi::money($difference, precision: 0).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= '<p class="mb-0">'.s("Enregistrez à nouveau votre déclaration pour repartir de ces montants. Si vous l'avez déjà déposée, ces écarts peuvent appeler une régularisation sur la prochaine.").'</p>';

		// Carte à liseré plutôt que bloc plein : le tableau reste lisible sur fond blanc
		return \main\DesignUi::getAccentCard('warning', NULL, s("Vos écritures ont changé depuis votre dernier enregistrement"), $h);

	}

	/**
	 * Les écritures datées d'avant la période que la déclaration prend, rangées par nature (VatLib::getCaughtUp()).
	 * Une seule carte, dont le liseré suit la nature qui demande le plus d'attention, et un intertitre par nature
	 * quand il y en a plusieurs : un seul tableau garde les colonnes alignées d'un bout à l'autre.
	 */
	private function getCaughtUpReport(array $caughtUp): string {

		$natures = array_filter($caughtUp);

		if($natures === []) {
			return '';
		}

		$isSingle = (count($natures) === 1);

		if(isset($natures['lost'])) {
			$accent = 'warning';
		} else if(isset($natures['rectification'])) {
			$accent = 'todo';
		} else {
			$accent = 'info';
		}

		$h = '';

		if($isSingle === FALSE) {
			$title = s("Des écritures datées d'avant cette période");
			$h .= '<p>'.s("Elles ont été saisies après le dépôt de la déclaration de leur période.").'</p>';
		} else if(isset($natures['lost'])) {
			$title = s("Une déduction de TVA ne peut plus être faite");
		} else if(isset($natures['rectification'])) {
			$title = array_filter($natures['rectification'], fn(array $row) => $row['reason'] !== 'threshold') === []
				? s("Des ventes d'un exercice précédent demandent une déclaration rectificative")
				: s("Des ventes demandent une déclaration rectificative");
		} else {
			$title = s("Des écritures datées d'avant cette période entrent dans cette déclaration");
			$h .= '<p>'.s("Elles ont été saisies après le dépôt de la déclaration de leur période.").'</p>';
		}

		$h .= '<div class="util-overflow-sm">';
			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Période d'origine").'</th>';
						$h .= '<th class="text-end">'.s("Taux").'</th>';
						$h .= '<th class="text-end">'.s("Base HT").'</th>';
						$h .= '<th class="text-end">'.s("TVA").'</th>';
						$h .= '<th>'.s("Où").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($natures as $nature => $rows) {

						if($isSingle === FALSE) {
							$h .= '<tr><td colspan="5"><b>'.match($nature) {
								'collected' => s("Ventes"),
								'deductible' => s("Achats"),
								'lost' => s("Déduction perdue"),
								'rectification' => s("À déclarer par une rectificative"),
								'rectified' => s("Déclarées par une rectificative"),
							}.'</b></td></tr>';
						}

						foreach($rows as $row) {

							$h .= '<tr>';
								$h .= '<td>'.new VatUi()->getPeriod($this->eStructure, $row).'</td>';
								$h .= '<td class="text-end">'.$this->getCaughtUpRate($row['vatRate']).'</td>';
								$h .= '<td class="text-end">'.\util\TextUi::money($row['base'], precision: 0).'</td>';
								$h .= '<td class="text-end">'.\util\TextUi::money($row['tax'], precision: 0).'</td>';
								$h .= '<td>'.$this->getCaughtUpPlace($nature, $row, $isSingle).'</td>';
							$h .= '</tr>';

						}

					}

				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		if($isSingle and isset($natures['lost'])) {
			$h .= '<p class="mb-0">'.$this->getLostText($natures['lost']).'</p>';
		}

		if(isset($natures['collected'])) {
			$h .= $this->getCaughtUpMention($natures['collected']);
		}

		if(isset($natures['rectification'])) {
			$h .= $this->getRectificationText($natures['rectification']);
		}

		return \main\DesignUi::getAccentCard($accent, NULL, $title, $h);

	}

	private function getCaughtUpRate(float $vatRate): string {

		return \util\TextUi::pc($vatRate, 2);

	}

	private function getCaughtUpPlace(string $nature, array $row, bool $isSingle): string {

		return match($nature) {
			'collected', 'deductible' => ($row['field'] === NULL) ? '' : s("case {value}", $row['field']),
			'lost' => $isSingle
				? s("non comptée")
				: s("non comptée, <link>délai échu</link> le {date}", ['link' => '<a href="'.self::DEDUCTION_DEADLINE_URL.'" target="_blank">', 'date' => \util\DateUi::numeric($row['deadline'])]),
			'rectification' => s("non comptée"),
			'rectified' => s("rectificative du {date}", ['date' => \util\DateUi::numeric($row['rectifiedAt'])]),
		};

	}

	private function getLostText(array $rows): string {

		$link = ['link' => '<a href="'.self::DEDUCTION_DEADLINE_URL.'" target="_blank">'];

		if(count($rows) === 1) {
			return s("L'<link>article 208 de l'annexe II au CGI</link> laissait jusqu'au {date} pour déduire cette TVA. L'écriture est rattachée à cette déclaration sans être comptée.", $link + ['date' => \util\DateUi::numeric($rows[0]['deadline'])]);
		}

		return s("L'<link>article 208 de l'annexe II au CGI</link> demande de déduire une TVA omise sur une déclaration déposée avant le 31 décembre de la deuxième année qui suit celle de l'omission. Ces écritures sont rattachées à cette déclaration sans être comptées.", $link);

	}

	/**
	 * La mention que le cadre de correspondance de la déclaration doit porter pour les recettes omises
	 * (BOI-TVA-DECLA-20-20-20-10, § 240), une phrase par période d'origine.
	 */
	private function getCaughtUpMention(array $rows): string {

		$byOrigin = [];

		foreach($rows as $row) {
			$byOrigin[$row['from']][] = $row;
		}

		$sentences = [];

		foreach($byOrigin as $rowsOrigin) {

			$amounts = array_map(fn(array $row) => s("{base} HT au taux de {rate}, soit {tax} de TVA", [
				'base' => \util\TextUi::money($row['base'], precision: 0),
				'rate' => $this->getCaughtUpRate($row['vatRate']),
				'tax' => \util\TextUi::money($row['tax'], precision: 0),
			]), $rowsOrigin);

			$sentences[] = s("Recettes omises de {period}, opérations réalisées du {from} au {to}, ajoutées à cette déclaration.", [
				'period' => mb_strtolower(new VatUi()->getPeriod($this->eStructure, $rowsOrigin[0])),
				'from' => \util\DateUi::numeric($rowsOrigin[0]['from']),
				'to' => \util\DateUi::numeric($rowsOrigin[0]['to']),
			]).' '.$this->getEnumeration($amounts).'.';

		}

		$h = '<p class="mb-1">'.s("À recopier dans le cadre de correspondance de votre déclaration :").'</p>';
		$h .= '<div class="util-block-inside">';
			$h .= '<span id="vat-caught-up-mention">'.implode(' ', $sentences).'</span>';
			$h .= ' '.\util\TextUi::copy('#vat-caught-up-mention', s("Mention copiée"), s("Copier"), 'btn btn-xs btn-outline-primary');
		$h .= '</div>';
		$h .= '<p class="mt-1">'.s("Un intérêt de retard est dû sur cette TVA. L'administration le calcule à partir de cette mention.").'</p>';

		return $h;

	}

	private function getEnumeration(array $items): string {

		$items = array_values($items);
		$last = array_pop($items);

		if($items === []) {
			return $last;
		}

		return s("{list} et {last}", ['list' => implode(', ', $items), 'last' => $last]);

	}

	/**
	 * Pourquoi les ventes ne se régularisent pas ici, une phrase par raison, puis le geste qui les fait entrer
	 * dans la déclaration sans les compter.
	 */
	private function getRectificationText(array $rows): string {

		$byRange = [];

		foreach($rows as $row) {
			$key = $row['reason'].'-'.($row['reason'] === 'threshold' ? $row['eFinancialYear']['id'] : $row['eDeclaration']['id']);
			$byRange[$key][$row['from']] = $row;
		}

		$h = '';

		foreach($byRange as $rowsRange) {

			$row = array_values($rowsRange)[0];

			$periods = $this->getEnumeration(array_map(fn(array $row) => mb_strtolower(new VatUi()->getPeriod($this->eStructure, $row)), $rowsRange));

			$h .= '<p>'.match($row['reason']) {
				'threshold' => s("La TVA collectée rectifiée sur l'exercice {year} dépasse {threshold}, le plafond au-delà duquel le <link>BOI-TVA-DECLA-20-20-20-10, § 245</link> demande une déclaration rectificative. Ces ventes se déclarent donc par une rectificative de {periods} et ne sont pas comptées ici.", [
					'year' => $row['eFinancialYear']->getLabel(),
					'threshold' => \util\TextUi::money(VatSetting::RECTIFICATION_THRESHOLD, precision: 0),
					'link' => '<a href="'.self::RECTIFICATION_URL.'" target="_blank">',
					'periods' => $periods,
				]),
				'refund' => s("Le remboursement du crédit de TVA demandé avec la déclaration de {period} a été obtenu, et le <link>BOI-TVA-DECLA-20-20-20-10, § 240</link> demande alors une déclaration rectificative pour les ventes omises avant elle. Ces ventes se déclarent donc par une rectificative de {periods} et ne sont pas comptées ici.", [
					'period' => mb_strtolower(new VatUi()->getPeriod($this->eStructure, ['from' => $row['eDeclaration']['from'], 'to' => $row['eDeclaration']['to']])),
					'link' => '<a href="'.self::RECTIFICATION_URL.'" target="_blank">',
					'periods' => $periods,
				]),
			}.'</p>';

		}

		if($this->isDisabled === FALSE) {
			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/vat/doMarkRectified', $this->eStructure).'" post-from="'.$this->vatParameters['from'].'" post-to="'.$this->vatParameters['to'].'" class="btn btn-sm btn-outline-primary" data-confirm="'.s("Ces ventes entreront dans cette déclaration sans y être comptées. Confirmez-vous les avoir déclarées par une rectificative ?").'">'.s("Déclaré par une rectificative").'</a>';
		}

		return $h;

	}

	/**
	 * Le remboursement d'un crédit décide si les ventes omises d'avant sa période se régularisent encore sur cette
	 * déclaration (BOI-TVA-DECLA-20-20-20-10, § 240) : la question se pose avant le formulaire, qui en dépend.
	 */
	private function getRefundQuestion(Declaration $eDeclarationRefund): string {

		$form = new \util\FormUi();

		$h = '<p>'.s("Vous l'avez demandé le {date} avec la déclaration de {period}, pour {amount}. Aucune écriture ne crédite encore le compte {account}.", [
			// Une demande faite sur le site des impôts n'a pas de date ici : elle part avec la déclaration
			'date' => \util\DateUi::numeric($eDeclarationRefund['refundAt'] ?? $eDeclarationRefund['declaredAt'], \util\DateUi::DATE),
			'period' => mb_strtolower(new VatUi()->getPeriod($this->eStructure, ['from' => $eDeclarationRefund['from'], 'to' => $eDeclarationRefund['to']])),
			'amount' => \util\TextUi::money($eDeclarationRefund->getRefundRequested(), precision: 0),
			'account' => \account\AccountSetting::VAT_REIMBURSE_CLASS,
		]).'</p>';

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/vat/declaration:doUpdateRefundReceived', $this->eStructure));

			$h .= $form->hidden('id', $eDeclarationRefund);
			// Sans group() : la carte pose déjà la question, un groupe la décalerait sous une colonne de libellé vide.
			// L'enveloppe garde le data-wrapper auquel le refus se rattache.
			$h .= '<div class="mb-1" data-wrapper="refundReceived">';
				$h .= $form->yesNo('refundReceived', NULL, ['yes' => s("Oui, il est arrivé"), 'no' => s("Pas encore")]);
			$h .= '</div>';
			$h .= $form->submit(s("Ouvrir la déclaration"));

		$h .= $form->close();

		return \main\DesignUi::getAccentCard('todo', NULL, s("Avez-vous reçu le remboursement de votre crédit de TVA ?"), $h, margin: '');

	}

	/**
	 * Déclarer fige les écritures que la déclaration prend, et au livre des recettes la déclaration elle-même
	 * (Declaration::acceptUpdate()) : le geste se pèse dès qu'il fige quelque chose.
	 */
	private function hasDeclareConsequences(): bool {

		return (
			$this->eDeclaration->acceptDeclare() and
			(
				$this->vatParameters['nOperationPending'] > 0 or
				$this->eDeclaration['financialYear']->isCashReceipts()
			)
		);

	}

	private function getDeclareWeigh(\structure\Structure $eStructure): string {

		if($this->hasDeclareConsequences() === FALSE) {
			return '';
		}

		$eDeclaration = $this->eDeclaration;

		$consequences = [];

		if($eDeclaration['financialYear']->isCashReceipts()) {
			$consequences[] = ['icon' => 'lock', 'text' => s("<b>La déclaration</b> ne pourra plus être modifiée. Pour la corriger, il faudra la rouvrir par « Corriger la déclaration ».")];
		}

		// Au livre, rien ne numérote : le dépôt rattache sans valider, et le rattachement survit à la réouverture
		if($this->vatParameters['nOperationPending'] > 0) {

			if($eDeclaration['financialYear']->isCashReceipts()) {
				$consequences[] = ['icon' => 'lock', 'text' => p(
					"<b>L'écriture rattachée à cette déclaration</b> ne pourra plus être modifiée ni supprimée, même si la déclaration est rouverte.",
					"<b>Les {value} écritures rattachées à cette déclaration</b> ne pourront plus être modifiées ni supprimées, même si la déclaration est rouverte.",
					$this->vatParameters['nOperationPending']
				)];
				$consequences[] = ['icon' => 'pencil', 'text' => s("<b>Une correction de ces écritures</b> passera par une nouvelle écriture, rattachée à la déclaration suivante.")];
			} else {
				$consequences[] = ['icon' => 'lock', 'text' => p(
					"<b>L'écriture rattachée à cette déclaration</b> sera validée et ne pourra plus être modifiée ni supprimée.",
					"<b>Les {value} écritures rattachées à cette déclaration</b> seront validées et ne pourront plus être modifiées ni supprimées.",
					$this->vatParameters['nOperationPending']
				)];
				$consequences[] = ['icon' => 'pencil', 'text' => s("<b>Une correction de ces écritures</b> passera par une écriture rectificative, rattachée à la déclaration suivante.")];
			}

		}

		$action = $this->form->button(s("J'ai déclaré sur le site des impôts"), [
			'class' => 'btn btn-outline-primary',
			'data-ajax' => \structure\StructureUi::urlConnected('/vat/declaration:doUpdateDeclareStatus', $eStructure),
			'post-id' => $eDeclaration['id'],
			'data-confirm' => s("Enregistrer cette déclaration comme déposée sur le site des impôts ?"),
		]);

		$h = '<div class="mt-2">';
			$h .= \main\DesignUi::getWeigh(
				'info',
				'send-check',
				s("Enregistrer la déclaration comme déposée sur le site des impôts"),
				NULL,
				$consequences,
				[],
				// Ni la validation ni le rattachement d'une écriture ne se défont par un geste, le dépôt seul se défait en rouvrant la déclaration
				$this->vatParameters['nOperationPending'] === 0
			);

			$h .= $action;
		$h .= '</div>';

		return $h;

	}

	protected function getButtons(\structure\Structure $eStructure): string {

		$eDeclaration = $this->eDeclaration;

		if($eDeclaration->acceptUpdate() === FALSE and $eDeclaration->acceptReset() === FALSE and $eDeclaration->acceptDeclare() === FALSE) {
			return '';
		}

		$h = '<div class="vat-form-buttons-container">';

			if($eDeclaration->acceptReset()) {
				$h .= $this->form->button(s("Réinitialiser"), [
					'class' => 'btn btn-outline-primary mr-2',
					'data-ajax' => \structure\StructureUi::urlConnected('/vat/declaration:doReset', $eStructure),
					'post-id' => $eDeclaration['id'],
					'data-confirm' => s("En réinitialisant, votre déclaration reviendra à l'état initial, c'est-à-dire celui que {siteName} vous a proposé à partir des écritures comptables. Vous perdrez toutes vos modifications et les ajouts que vous avez faits. Voulez-vous continuer ?"),
				]);
			}

			if($eDeclaration->acceptUpdate()) {

				// Une déclaration déposée ne se sauvegarde qu'en comptabilité d'engagement, et la sauvegarde la rouvre
				// (DeclarationLib::saveCerfa())
				$attributesSubmit = $eDeclaration->isDeclared()
					? ['data-confirm' => s("Cette déclaration est enregistrée comme déposée. En la sauvegardant, vous la remettez en brouillon. Il faudra ensuite enregistrer le dépôt de la déclaration rectificative depuis l'onglet Général. Voulez-vous continuer ?")]
					: [];

				$h .= $this->form->submit(s("Sauvegarder"), $attributesSubmit);

			}

			if($eDeclaration->acceptDeclare() and $this->hasDeclareConsequences() === FALSE) {

				$h .= $this->form->button(s("J'ai déclaré sur le site des impôts"), [
					'class' => 'btn btn-outline-primary ml-2',
					'data-ajax' => \structure\StructureUi::urlConnected('/vat/declaration:doUpdateDeclareStatus', $eStructure),
					'post-id' => $eDeclaration['id'],
				]);

			}

			if($eDeclaration->exists() and $eDeclaration['declaredAt'] !== NULL) {
				$h .= '<div class="ml-1 util-annotation">'.s("Déclarée le {date}<br />par {user}", ['date' => \util\DateUi::numeric($eDeclaration['declaredAt'], \util\DateUi::DATE), 'user' => $eDeclaration['declaredBy']->getName()]).'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getRefundAction(string $requestedField): string {

		return new RefundUi()->getAction($this->eStructure, $this->eDeclaration, $requestedField);

	}

	/**
	 * Case « néant » du haut de formulaire (0010), à cocher quand aucune ligne n'est servie.
	 *
	 * Le 3517-AGR ne la porte pas : son UI ne l'affiche donc pas.
	 */
	protected function getEmptyDeclaration(): string {

		$h = '<div class="vat-cerfa-empty">';
			$h .= $this->form->checkbox('0010', '1', [
				'checked' => ((int)($this->data['0010'] ?? 0) === 1),
				'callbackLabel' => fn($input) => $input.' '.s("Si vous n'avez à remplir aucune ligne de ce formulaire, cochez cette case pour déposer une déclaration « néant »"),
			] + $this->attributes);
			$h .= '<span class="vat-cerfa-identifier">'.s("0010").'</span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Titre d'un cadre du formulaire (I - TVA BRUTE, A - Montant des opérations réalisées…).
	 */
	protected function chapter(string $label, int $colspan): string {

		return '<tr><th class="vat-cerfa-chapter-title" colspan="'.$colspan.'">'.$label.'</th></tr>';

	}

	/**
	 * Intertitre à l'intérieur d'un cadre.
	 */
	protected function subtitle(string $label, int $colspan, bool $upper = TRUE): string {

		return '<tr><th class="vat-cerfa-title'.($upper ? ' vat-upper' : '').'" colspan="'.$colspan.'">'.$label.'</th></tr>';

	}

	/**
	 * Les lignes des DOM ne sont pré-remplies que pour une structure qui y déclare : ailleurs, aucun
	 * de leurs taux n'est relevé dans les écritures (`getTaxRates()`).
	 */
	protected function isVatDom(): bool {

		return ($this->eStructure->getVatZone() === \product\ProductSetting::VAT_ZONE_DOM);

	}

	/**
	 * Repère de ligne du CERFA. Une case que {siteName} ne pré-remplit pas est signalée à
	 * l'utilisateur, qui sait ainsi ce qu'il lui reste à saisir lui-même.
	 */
	protected function number(string $number, bool $auto): string {

		return '<td class="vat-cerfa-number">'.($auto ? $number : '<span class="vat-not-auto">'.$number.'</span>').'</td>';

	}

	/**
	 * Intitulé d'une taxe dont la base se saisit en deux colonnes, suivi des en-têtes de celles-ci.
	 */
	protected function splitBaseHeader(string $label): string {

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<th colspan="4">'.$label.'</th>';
			$h .= '<td class="vat-cerfa-identifier"></td>';
			$h .= '<td class="vat-cerfa-input"></td>';
		$h .= '</tr>';

		$h .= '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td>'.s("Base imposable").'</td>';
			$h .= '<td class="font-sm text-center">'.s("Sur les abonnements (a)").'</td>';
			$h .= '<td class="font-sm text-center">'.s("Sur les paiements à l'acte (b)").'</td>';
			$h .= '<td class="font-sm text-center">'.s("Total a + b").'</td>';
			$h .= '<td class="vat-cerfa-identifier"></td>';
			$h .= '<td class="vat-cerfa-input"></td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne à base ventilée : les deux colonnes sont saisies, le total et la taxe sont calculés.
	 */
	protected function splitBaseLine(string $number, string $label, string $field): string {

		$h = '<tr>';
			$h .= $this->number($number, FALSE);
			$h .= '<td><span class="ml-1">'.$label.'</span></td>';
			$h .= $this->input($field.'-base-a');
			$h .= $this->input($field.'-base-b');
			$h .= $this->input($field.'-base');
			$h .= $this->identifier($field);
			$h .= $this->input($field);
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Une ligne du cadre des accises sur les énergies, commune à la CA3 et au 3517-S.
	 *
	 * Les colonnes muettes sont celles que le formulaire laisse vides : pas de crédit pour le gazole
	 * non routier agricole, pas de taxe due pour les autres produits énergétiques.
	 */
	protected function exciseLine(string $label, ?string $credit, ?array $imputed, ?array $remainder, ?array $due, bool $strong = FALSE): string {

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td>'.($strong ? '<b>'.$label.'</b>' : $label).'</td>';

			if($credit === NULL) {
				$h .= '<td class="vat-cerfa-number" colspan="7"></td>';
			} else {

				$h .= '<td class="vat-cerfa-input">'.$this->form->number($credit, $this->data[$credit] ?? 0, $this->attributes).'</td>';

				foreach([$imputed, $remainder] as [$field, $code]) {
					$h .= '<td class="vat-cerfa-number">'.$field.'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.$code.'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes).'</td>';
				}

			}

			if($due === NULL) {
				$h .= '<td class="vat-cerfa-number" colspan="3"></td>';
			} else {
				[$field, $code] = $due;
				$h .= '<td class="vat-cerfa-number">'.$field.'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.$code.'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes).'</td>';
			}

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes des produits pétroliers du cadre des accises, depuis la CA3 2027 et le 3517-AGR de l'exercice 2026 : le crédit
	 * des transporteurs routiers et des taxis se déclare brut (A), diminué de l'avance perçue l'année d'avant par les taxis
	 * (B), et c'est le net (C) qui s'impute ou se rembourse. Les autres usages n'ont ni crédit constaté ni crédit imputé,
	 * seulement un reliquat ou une taxe due.
	 */
	protected function exciseOthersLines(): string {

		$h = $this->exciseLine(
			'<b>'.s("Accise sur les produits pétroliers et assimilés (transporteurs routiers et taxis)").'</b><br/>'.s("A - Crédit constaté brut"),
			'others', ['XA', '8105'], ['YA', '8115'], ['ZA', '8124']
		);

		foreach([
			'others-advance' => s("B - Avance perçue en {value} (pour les taxis uniquement)", $this->lastYear),
			'others-net' => s("C - Crédit constaté net (A - B si > 0), à reporter en XA et/ou YA"),
		] as $field => $label) {

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td>'.$label.'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-number" colspan="9"></td>';
			$h .= '</tr>';

		}

		$h .= '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td><b>'.s("Accise sur les produits pétroliers et assimilés (autres usages)").'</b></td>';
			$h .= '<td class="vat-cerfa-number" colspan="4"></td>';

			foreach([['WA', '8116'], ['WB', '8126']] as [$field, $code]) {
				$h .= '<td class="vat-cerfa-number">'.$field.'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.$code.'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes).'</td>';
			}

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne TOTAL du cadre des accises : chaque total porte sous sa lettre la formule du formulaire
	 * et la ligne où il se reporte.
	 *
	 * Les termes recopient l'imprimé de chaque millésime, dans son ordre, et ne se tirent pas des
	 * constantes du Lib : celles-ci disent ce que le calcul additionne, pas ce que le formulaire
	 * affiche. La formule va à la ligne tous les trois termes, parce que sa largeur fixe celle de la
	 * paire lettre et code sur toute la colonne.
	 *
	 * @param array $totals Un total par entrée : lettre de la case, termes de la formule, ligne de report.
	 */
	protected function exciseTotalLine(array $totals): string {

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td><b>'.s("TOTAL").'</b></td>';
			$h .= $this->input('total');

			foreach($totals as [$field, $terms, $report]) {

				$formula = implode('<br />+', array_map(fn(array $chunk) => implode('+', $chunk), array_chunk($terms, 3)));

				$h .= '<td class="vat-cerfa-number" colspan="2">'.$field;
					$h .= '<div class="font-sm text-center">('.$formula.')<br />'.s("à reporter<br />ligne {value}", $report).'</div>';
				$h .= '</td>';
				$h .= $this->input($field);

			}

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Colonne du code de télédéclaration.
	 *
	 * Les cases que le CERFA ne numérote pas — totaux de cadre, blocs de calcul internes — laissent
	 * la colonne vide : le nom du champ ne veut rien dire pour l'utilisateur, qui lit le formulaire.
	 */
	protected function identifier(string $field): string {

		$code = (preg_match('/^\d{4}$/', $field) === 1 ? $field : '');

		if(in_array($field, $this->getDetailFields(), TRUE)) {
			$code = '<a href="'.$this->getDetailUrl($field).'">'.$code.'</a>';
		}

		return '<td class="vat-cerfa-identifier">'.$code.'</td>';

	}

	/**
	 * Les cases dont le code ouvre le détail de leur montant pré-rempli, dans un panneau. Le lien reste sur une
	 * déclaration déposée : le détail et son aide servent aussi à relire ce qui a été déclaré.
	 */
	protected function getDetailFields(): array {
		return [];
	}

	private function getDetailUrl(string $field): string {

		return \structure\StructureUi::urlConnected('/declaration-de-tva/detail', $this->eStructure).'&'.http_build_query(array_filter([
			'from' => $this->vatParameters['from'],
			'field' => $field,
			'id' => $this->eDeclaration->exists() ? $this->eDeclaration['id'] : NULL,
		]));

	}

	protected function input(string $field, array $attributes = []): string {

		return '<td class="vat-cerfa-input">'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes + $attributes).'</td>';

	}

	/**
	 * Cases d'une ligne ventilée en colonnes, chacune avec sa légende au-dessus de sa saisie. Elles
	 * se posent en grille et non en tableau interne : un tableau impose à sa cellule la somme de ses
	 * colonnes, et donc au cadre entier, quand une grille laisse les cases passer à la ligne.
	 *
	 * @param array $boxes Une case par entrée : légende, nom du champ, et lettre de colonne quand le
	 * formulaire en porte une hors de la légende.
	 */
	protected function boxes(string $label, array $boxes): string {

		$h = '<div class="vat-cerfa-boxes">';
			$h .= '<div class="vat-cerfa-boxes-label">'.$label.'</div>';

			foreach($boxes as [$caption, $field, $letter]) {

				$h .= '<div class="vat-cerfa-box">';
					$h .= '<div class="font-sm text-center">'.$caption.'</div>';
					$h .= '<div class="vat-cerfa-box-input">';
						if($letter !== NULL) {
							$h .= '<span>'.$letter.'</span>';
						}
						$h .= $this->form->number($field, $this->data[$field] ?? 0, $this->attributes);
					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Case d'une ligne répétée : une collectivité, une commune, une société membre d'un groupe.
	 *
	 * Le champ se poste en `propriete[<index>]`, que PHP range en tableau sous `propriete` — c'est
	 * cette forme-là que CerfaLib::sumIndexed() totalise et que la déclaration enregistre. La valeur
	 * se relit donc dans le tableau, et non sous une clé littérale `propriete[<index>]`, qui
	 * n'existe jamais : la saisie était bien enregistrée et bien totalisée, mais le formulaire la
	 * réaffichait vide.
	 */
	protected function indexedInput(string $field, int $index, array $attributes = [], string $cellClass = 'vat-cerfa-input'): string {

		return '<td class="'.$cellClass.'">'.$this->form->number($field.'['.$index.']', $this->data[$field][$index] ?? 0, $this->attributes + $attributes).'</td>';

	}

	/**
	 * Même chose pour une case qui ne porte pas un montant.
	 *
	 * Un code INSEE (01004, 2A004), un SIREN ou une dénomination sociale ne sont pas des nombres :
	 * saisis dans une case numérique, ils perdent leur zéro initial, refusent une lettre, ou ne
	 * s'écrivent pas du tout.
	 */
	protected function indexedText(string $field, int $index, array $attributes = [], string $cellClass = 'vat-cerfa-input'): string {

		return '<td class="'.$cellClass.'">'.$this->form->text($field.'['.$index.']', $this->data[$field][$index] ?? NULL, $this->attributes + $attributes).'</td>';

	}

	/**
	 * Ligne à montant seul, dans un cadre qui n'a pas de colonne de base.
	 *
	 * $labelColspan : largeur du libellé, quand le cadre est plus large que quatre colonnes.
	 */
	protected function line(string $number, string $label, string $field, bool $auto = TRUE, int $labelColspan = 1): string {

		$h = '<tr>';
			$h .= $this->number($number, $auto);
			$h .= '<td'.($labelColspan > 1 ? ' colspan="'.$labelColspan.'"' : '').'>'.$label.'</td>';
			$h .= $this->identifier($field);
			$h .= $this->input($field);
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne du cadre des taxes assimilées : la base imposable précède le code de la case, comme sur
	 * le formulaire imprimé.
	 *
	 * Le libellé de la colonne de base est porté par la ligne elle-même (« Base imposable »,
	 * « Nombre d'actes », « Nombre d'hectolitres »…) : d'une taxe à l'autre, ce n'est pas la même
	 * grandeur qui est saisie.
	 *
	 * Nommage de cette colonne, selon la GRANDEUR saisie : `-base` pour une base imposable en euros,
	 * `-number` pour une quantité — nombre d'actes, d'hectolitres, de kilomètres, d'établissements,
	 * de tonnes, de passagers, de véhicules. Un même compteur portait selon les millésimes
	 * `-number`, `-count` ou `-qty` : rien ne s'en trouvait cassé, mais rien ne disait non plus
	 * lequel des trois était le bon.
	 *
	 * Le critère n'est PAS de savoir si une formule lit la colonne, ce qu'une première rédaction de
	 * cette règle laissait croire. Une base imposable dont le taux n'est pas publié n'est lue par
	 * personne et reste une base ; le jour où la DGFiP publie son taux, la case se met à être
	 * liquidée sans changer de nature. Un critère qui dépend du millésime imposerait de renommer un
	 * champ déjà enregistré, ce que la colonne JSON des déclarations ne pardonne pas.
	 */
	protected function basedLine(string $number, string $label, string $field, string $baseLabel, int $labelColspan = 1, array $baseAttributes = [], ?string $baseField = NULL): string {

		$h = '<tr>';
			$h .= $this->number($number, FALSE);
			$h .= '<td'.($labelColspan > 1 ? ' colspan="'.$labelColspan.'"' : '').'>'.$label.'</td>';
			$h .= '<td class="text-center font-sm">'.$baseLabel.'</td>';
			$h .= $this->input($baseField ?? $field.'-base', $baseAttributes);
			$h .= $this->identifier($field);
			$h .= $this->input($field);
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne à montant seul dans un cadre qui porte aussi des lignes à base et taxe : la colonne des
	 * bases reste vide, pour que le montant tombe bien dans la colonne des montants.
	 */
	protected function amountLine(string $number, string $label, string $field, bool $auto = TRUE): string {

		$h = '<tr>';
			$h .= $this->number($number, $auto);
			$h .= '<td>'.$label.'</td>';
			$h .= $this->identifier($field);
			$h .= '<td class="vat-cerfa-input"></td>';
			$h .= $this->input($field);
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne à base et taxe.
	 *
	 * Le taux, quand il est connu, est porté par la case de base : le script s'en sert pour proposer
	 * la taxe, sauf si la case est calculée par le serveur. Sur une ligne collectée, la proposition
	 * écrase la TVA réellement enregistrée — c'est permis, mais l'écart avec la comptabilité est
	 * alors signalé à l'utilisateur (cf. data-collected).
	 */
	protected function taxedLine(string $number, string $label, string $field, ?float $rate = NULL, bool $auto = TRUE): string {

		$h = '<tr>';
			$h .= $this->number($number, $auto);
			$h .= '<td>'.$label.'</td>';
			$h .= $this->identifier($field);
			$h .= $this->input($field.'-base', $rate !== NULL ? ['data-rate' => $rate] : []);
			$h .= $this->input($field);
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne de total, dont le libellé court sur toute la largeur du cadre.
	 */
	protected function totalLine(string $number, string $label, string $field, int $colspan): string {

		$h = '<tr class="vat-cerfa-total">';
			$h .= '<td class="vat-cerfa-number">'.$number.'</td>';
			$h .= '<td colspan="'.$colspan.'">'.$label.'</td>';
			$h .= $this->input($field);
		$h .= '</tr>';

		return $h;

	}

}
?>
