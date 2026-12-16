<?php
namespace selling;

/**
 * Le registre des documents de vente déposés dans le parc, dans l'administration de Ouvretaferme (lot
 * registre du chantier ticket-balance). Il montre ce qui a été lu, corrigé et importé, sans rien en dire
 * à la structure : aucun geste n'y écrit, et aucun lien ne mène à un écran de la structure (G-7).
 */
class ExternalRegisterUi {

	const URL = '/selling/admin/externalRegister';
	const URL_DOCUMENT = '/selling/admin/external';

	public function __construct() {

		\Asset::css('external', 'document.css');

	}

	public function getSearchForm(\Search $search, array $counts): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(self::URL, ['method' => 'get', 'class' => 'util-search']);

			$h .= $form->searchField($form->number('id', $search->get('id'), ['placeholder' => s("ID")]));

			$h .= $form->searchField($form->text('name', $search->get('name'), ['placeholder' => s("Nom de structure")]));

			$types = [];
			foreach($counts['types'] as $type => $count) {
				$types[$type] = s("{type} · {value}", ['type' => \external\DocumentUi::p('type')->values[$type], 'value' => \util\TextUi::number($count)]);
			}

			$h .= $form->searchField($form->select('type', $types, $search->get('type'), ['placeholder' => s("Tous les types")]));

			$statuses = [];
			foreach($counts['statuses'] as $status => $count) {
				$statuses[$status] = s("{status} · {value}", ['status' => self::p('status')->values[$status], 'value' => \util\TextUi::number($count)]);
			}

			$h .= $form->searchField($form->select('status', $statuses, $search->get('status'), ['placeholder' => self::p('status')->label]));

			$doubts = [];
			foreach($counts['doubts'] as $doubt => $count) {
				$doubts[$doubt] = s("{doubt} · {value}", ['doubt' => self::getDoubtName($doubt), 'value' => \util\TextUi::number($count)]);
			}

			$h .= $form->searchField($form->select('doubt', $doubts, $search->get('doubt'), ['placeholder' => s("Doutes et corrections")]));

			$h .= $form->searchSubmit(self::URL, $search->notEmpty(), $counts['total']);

		$h .= $form->close();

		return $h;

	}

	public function getRegister(\Collection $cExternalRegister, \Search $search, array $counts, int $page): string {

		if($counts['total'] === 0) {

			// La structure borne ce qui a été déposé, les autres filtres seulement ce qui en est vu
			return \main\DesignUi::getBlockEmpty($search->notEmpty(['id', 'name']) ? s("Aucun document ne correspond à cette recherche") : s("Aucun document déposé"));

		}

		$h = $this->getProgress($search, $counts);

		if($cExternalRegister->empty()) {
			$h .= '<div class="util-empty">'.s("Aucun document.").'</div>';
			return $h;
		}

		$h .= $this->getList($cExternalRegister);
		$h .= \util\TextUi::pagination($page, $counts['total'] / ExternalRegisterLib::PER_PAGE);

		return $h;

	}

	/**
	 * La barre va du plus rassurant au plus urgent ; sa piste nue porte ce qui n'accuse pas le document,
	 * un abandon ou une lecture interrompue, chacun nommé dans la légende.
	 */
	protected function getProgress(\Search $search, array $counts): string {

		$structures = p("{value} structure", "{value} structures", $counts['structures'], ['value' => \util\TextUi::number($counts['structures'])]);

		$h = '<div class="mb-2">';

			$h .= '<p class="mb-1">';
				$h .= p("{value} document de vente déposé par {structures}.", "{value} documents de vente déposés par {structures}.", $counts['total'], ['value' => \util\TextUi::number($counts['total']), 'structures' => $structures]);
			$h .= '</p>';

			$statuses = $counts['statuses'];

			$refused = [p("{value} refusé", "{value} refusés", $statuses[ExternalRegister::REFUSED], ['value' => \util\TextUi::number($statuses[ExternalRegister::REFUSED])])];

			if($statuses[ExternalRegister::UNREADABLE] > 0) {
				$refused[] = p("{value} illisible", "{value} illisibles", $statuses[ExternalRegister::UNREADABLE], ['value' => \util\TextUi::number($statuses[ExternalRegister::UNREADABLE])]);
			}

			$parts = [
				'imported' => ['success', p("{value} importé", "{value} importés", $counts['parts']['imported'], ['value' => \util\TextUi::number($counts['parts']['imported'])])],
				'read' => ['selling', p("{value} à importer", "{value} à importer", $counts['parts']['read'], ['value' => \util\TextUi::number($counts['parts']['read'])])],
				'refused' => ['danger', implode(', ', $refused)],
			];

			$h .= \main\DesignUi::getProgress(array_map(fn(string $part) => [$counts['percents'][$part], $parts[$part][0]], array_keys($parts)));

			$others = [];

			foreach([ExternalRegister::READING, ExternalRegister::FAILED, ExternalRegister::ABANDONED, ExternalRegister::SALE_DELETED, ExternalRegister::DELETED] as $status) {
				if($statuses[$status] > 0) {
					$others[] = $this->getStatusCount($status, $statuses[$status]);
				}
			}

			$entries = [];
			foreach($parts as [$color, $label]) {
				$entries[] = \main\DesignUi::getLegendItem($label, \main\DesignUi::getLegendMark('bg-'.$color));
			}
			if($others !== []) {
				$entries[] = \main\DesignUi::getLegendItem(implode(', ', $others), \main\DesignUi::getLegendMark('bg-background-even'));
			}
			$h .= \main\DesignUi::getLegend($entries, class: 'mt-1');

		$h .= '</div>';

		return $h;

	}

	protected function getStatusCount(string $status, int $value): string {

		$arguments = ['value' => \util\TextUi::number($value)];

		return match($status) {
			ExternalRegister::READING => p("{value} en lecture", "{value} en lecture", $value, $arguments),
			ExternalRegister::FAILED => p("{value} lecture interrompue", "{value} lectures interrompues", $value, $arguments),
			ExternalRegister::ABANDONED => p("{value} abandonné", "{value} abandonnés", $value, $arguments),
			ExternalRegister::SALE_DELETED => p("{value} vente supprimée", "{value} ventes supprimées", $value, $arguments),
			ExternalRegister::DELETED => p("{value} effacé", "{value} effacés", $value, $arguments),
		};

	}

	/**
	 * Sans `util-overflow-*`, qui sortirait « Ouvrir » du champ sur un téléphone : les colonnes masquées
	 * suffisent, et la date passe sous la structure.
	 */
	protected function getList(\Collection $cExternalRegister): string {

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="hide-sm-down">'.s("Déposé le").'</th>';
					$h .= '<th>'.s("Structure").'</th>';
					$h .= '<th class="hide-md-down">'.s("Par").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Fichiers").'</th>';
					$h .= '<th class="hide-md-down">'.s("Type lu").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Doutes et corrections").'</th>';
					$h .= '<th class="text-end">'.s("Montant TTC").'</th>';
					$h .= '<th>'.self::p('status')->label.'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cExternalRegister as $eExternalRegister) {

					$depositedAt = \util\DateUi::numeric($eExternalRegister['depositedAt'], \util\DateUi::DATE_HOUR_MINUTE);

					$deleted = in_array($eExternalRegister['status'], [ExternalRegister::SALE_DELETED, ExternalRegister::DELETED], TRUE);

					$h .= '<tr'.($deleted ? ' class="external-register-deleted"' : '').'>';

						$h .= '<td class="td-min-content hide-sm-down">'.$depositedAt.'</td>';

						$h .= '<td>';
							$h .= '<a href="/structure/admin/?id='.$eExternalRegister['structure']['id'].'"><b>'.\structure\StructureUi::getAdminName($eExternalRegister['structure']).'</b></a>';
							$h .= '<div class="util-annotation">'.s("#{structure} · document {value}", ['structure' => $eExternalRegister['structure']['id'], 'value' => $eExternalRegister['document']]).'</div>';
							$h .= '<div class="util-annotation hide-md-up">'.$depositedAt.'</div>';
						$h .= '</td>';

						$h .= '<td class="td-min-content hide-md-down">'.($eExternalRegister['depositedBy']->empty() ? \util\TextUi::none() : $this->getUserLink($eExternalRegister['depositedBy'])).'</td>';
						$h .= '<td class="td-min-content hide-sm-down">'.$this->getFilesName($eExternalRegister).'</td>';
						$h .= '<td class="hide-md-down">'.(($eExternalRegister['type'] === NULL) ? \util\TextUi::none() : \external\DocumentUi::p('type')->values[$eExternalRegister['type']]).'</td>';
						$h .= '<td class="font-sm hide-sm-down">'.$this->getDoubtsAndCorrections($eExternalRegister).'</td>';

						$h .= '<td class="text-end td-min-content">';
							$h .= ($eExternalRegister['amountIncludingVat'] === NULL) ? \util\TextUi::none() : \util\TextUi::money($eExternalRegister['amountIncludingVat']);
						$h .= '</td>';

						$h .= '<td>';
							$h .= $this->getStatus($eExternalRegister);
							$h .= $this->getSaleDetails($eExternalRegister);
						$h .= '</td>';

						$h .= '<td class="td-min-content">';
							if($deleted === FALSE) {
								$h .= '<a href="'.self::urlDocument($eExternalRegister).'" class="btn btn-xs btn-outline-primary">'.s("Ouvrir").'</a>';
							}
						$h .= '</td>';

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getUserLink(\user\User $eUser): string {
		return '<a href="/user/admin/?id='.$eUser['id'].'">'.\user\UserUi::name($eUser).'</a>';
	}

	protected function getFilesName(ExternalRegister $eExternalRegister): string {

		if($eExternalRegister['files'] === 0) {
			return '<span class="color-muted">'.s("Fichiers effacés").'</span>';
		}

		return match($eExternalRegister['fileType']) {
			ExternalRegister::PDF => \Asset::icon('file-pdf').' '.s("PDF"),
			ExternalRegister::XLS => \Asset::icon('file-spreadsheet').' '.s("Fichier Excel"),
			ExternalRegister::PHOTO => \Asset::icon('file-earmark-image').' '.p("{value} photo", "{value} photos", $eExternalRegister['files']),
		};

	}

	/**
	 * Les doutes que la lecture a laissés, puis ce que la structure a corrigé.
	 */
	protected function getDoubtsAndCorrections(ExternalRegister $eExternalRegister): string {

		$items = [];

		foreach(ExternalRegisterLib::DOUBTS as $doubt => $bit) {
			if($eExternalRegister['doubts']->value($bit)) {
				$items[] = self::getDoubtName($doubt);
			}
		}

		$fields = [];

		foreach(ExternalRegisterLib::CORRECTED as $property => $bit) {
			if($eExternalRegister['corrected']->value($bit)) {
				$fields[] = self::getFieldName($property);
			}
		}

		if($fields !== []) {
			$last = array_pop($fields);
			$items[] = ($fields === []) ?
				s("{value} corrigé", $last) :
				s("{list} et {value} corrigés", ['list' => implode(', ', $fields), 'value' => mb_strtolower($last)]);
		}

		if($eExternalRegister['corrected']->value(ExternalRegister::LINES)) {
			$items[] = s("Lignes corrigées");
		}

		if($items === []) {
			return '';
		}

		// Une seule capitale, en tête de la liste
		$first = array_shift($items);

		return implode(', ', array_merge([$first], array_map(mb_strtolower(...), $items)));

	}

	/**
	 * Un seul statut, le plus avancé (G-3). Les badges de la structure là où elle en a.
	 */
	protected function getStatus(ExternalRegister $eExternalRegister): string {

		$class = match($eExternalRegister['status']) {
			ExternalRegister::READING, ExternalRegister::FAILED => 'badge-outline',
			ExternalRegister::UNREADABLE, ExternalRegister::REFUSED => 'badge-danger',
			ExternalRegister::READ => 'badge-info',
			ExternalRegister::IMPORTED => 'badge-success',
			ExternalRegister::ABANDONED, ExternalRegister::CREDITED, ExternalRegister::SALE_DELETED, ExternalRegister::DELETED => 'badge-neutral',
		};

		// Le refus dit sa raison, et une facture s'accorde au féminin
		if($eExternalRegister['status'] === ExternalRegister::REFUSED) {
			$name = \external\DocumentUi::p('refusal')->values[$eExternalRegister['refusal']];
		} else if($eExternalRegister['type'] === ExternalRegister::INVOICE and $eExternalRegister['status'] === ExternalRegister::IMPORTED) {
			$name = s("Importée");
		} else if($eExternalRegister['type'] === ExternalRegister::INVOICE and $eExternalRegister['status'] === ExternalRegister::CREDITED) {
			$name = s("Corrigée par un avoir");
		} else {
			$name = self::p('status')->values[$eExternalRegister['status']];
		}

		return '<span class="badge '.$class.'">'.$name.'</span>';

	}

	protected function getSaleDetails(ExternalRegister $eExternalRegister): string {

		$eSale = $eExternalRegister['sale'];

		if(
			$eSale->empty() or
			$eExternalRegister['status'] === ExternalRegister::SALE_DELETED
		) {
			return '';
		}

		$h = '<div class="util-annotation">'.s("Vente n°{value}", $eSale['document']).'</div>';
		$h .= '<div class="util-annotation">'.$this->getCustomer($eSale).'</div>';

		return $h;

	}

	// Un client particulier ne se nomme pas dans l'administration
	protected function getCustomer(Sale $eSale): string {

		if($eSale['customer']->empty()) {
			return '';
		}

		return ($eSale['type'] === Sale::PRIVATE) ? s("Client particulier") : encode($eSale['customer']['name']);

	}

	/**
	 * La fiche d'un document, en lecture seule (G-7) : ni formulaire, ni lien vers un écran de la
	 * structure. Sans détail à lire, seul le résumé du registre se montre, et la phrase dit pourquoi
	 * (G-9, CL-112).
	 */
	public function getDocument(ExternalRegister $eExternalRegister, \external\Document $eDocument, Sale $eSale, array $rows, \Collection $cUnit, bool $readable, string $origin): string {

		$h = \main\DesignUi::getPageHeader(
			title: \structure\StructureUi::getAdminName($eExternalRegister['structure']),
			context: s("#{structure} · document {value}", ['structure' => $eExternalRegister['structure']['id'], 'value' => $eExternalRegister['document']]),
			state: $this->getStatus($eExternalRegister),
			back: encode($origin)
		);

		if($eDocument->empty()) {

			$h .= '<div class="util-block-info">';
				$h .= $readable ?
					s("Ce document n'existe plus dans la base de la structure. Le registre n'en garde que ce résumé.") :
					s("La base de {value} n'est pas à jour, le détail ne peut pas s'y lire. Le registre n'en garde que ce résumé.", encode($eExternalRegister['structure']['name']));
			$h .= '</div>';

			$h .= '<dl class="util-presentation util-presentation-1">';
				if($eExternalRegister['type'] !== NULL) {
					$h .= '<dt>'.s("Type lu").'</dt>';
					$h .= '<dd>'.\external\DocumentUi::p('type')->values[$eExternalRegister['type']].'</dd>';
				}
				if($eExternalRegister['amountIncludingVat'] !== NULL) {
					$h .= '<dt>'.s("Montant total TTC").'</dt>';
					$h .= '<dd>'.\util\TextUi::money($eExternalRegister['amountIncludingVat']).'</dd>';
				}
				$h .= $this->getDates($eExternalRegister);
			$h .= '</dl>';

			return $h;

		}

		$content = $this->getReading($eExternalRegister, $eDocument);
		$content .= $this->getDoubts($eExternalRegister);
		$content .= $this->getLines($eDocument, $rows, $cUnit);

		if($eDocument['cDocumentDeducted']->notEmpty()) {
			$content .= $this->getDeducted($eDocument, $eSale);
		}

		$outcome = $this->getOutcome($eExternalRegister, $eDocument, $eSale);

		if($outcome !== '') {
			$content .= '<h3 class="mt-2">'.self::p('status')->label.'</h3>';
			$content .= $outcome;
		}

		$content .= '<h3 class="mt-2">'.s("Dates").'</h3>';
		$content .= '<dl class="util-presentation util-presentation-1">'.$this->getDates($eExternalRegister).'</dl>';

		$h .= \main\DesignUi::getLayoutAside($content, $this->getFiles($eExternalRegister, $eDocument), NULL);

		return $h;

	}

	/**
	 * Lu, puis aujourd'hui. Une valeur que la structure a corrigée se lit barrée avant la nouvelle, en
	 * gras. Un document lu avant le registre n'a pas de valeur lue connue (T-9) : la colonne disparaît,
	 * et une phrase dit pourquoi.
	 */
	protected function getReading(ExternalRegister $eExternalRegister, \external\Document $eDocument): string {

		$known = ($eExternalRegister['readAt'] !== NULL);
		$invoice = ($eDocument['type'] === \external\Document::INVOICE);

		$linesRead = $eExternalRegister['readLines'];

		$values = [];

		// Le type d'un document que la lecture n'a pas accepté est celui par défaut, pas une lecture
		if($eExternalRegister['type'] !== NULL) {
			$values[s("Type")] = [\external\DocumentUi::p('type')->values[$eDocument['type']], NULL];
		}

		$values += [
			s("Date de la vente") => [$this->getDate($eDocument['date']), $this->getDate($eExternalRegister['readDate'])],
			s("Montant total TTC") => [$this->getMoney($eDocument['amountIncludingVat']), $this->getMoney($eExternalRegister['readAmountIncludingVat'])],
			s("dont TVA") => [$this->getMoney($eDocument['vat']), $this->getMoney($eExternalRegister['readVat'])],
		];

		if($invoice === FALSE) {
			$values[s("Espèces")] = [$this->getMoney($eDocument['cash']), $this->getMoney($eExternalRegister['readCash'])];
			$values[s("Autres règlements")] = [$this->getMoney($eDocument['nonCash']), $this->getMoney($eExternalRegister['readNonCash'])];
			$values[s("Tickets")] = [$this->getNumber($eDocument['tickets']), $this->getNumber($eExternalRegister['readTickets'])];
		}

		if(in_array($eExternalRegister['status'], ExternalRegisterLib::STATUSES_WITH_LINES, TRUE)) {
			$values[s("Lignes")] = [(string)$eDocument['cLine']->count(), ($linesRead === NULL) ? NULL : (string)count($linesRead)];
			$values[s("Somme des lignes")] = [\util\TextUi::money($eDocument['amountLines']), ($linesRead === NULL) ? NULL : \util\TextUi::money($eExternalRegister['readAmountLines'])];
		}

		if($eDocument['report'] !== NULL) {
			$values[s("Rapport")] = [encode($eDocument['report']), NULL];
		}

		if($eDocument['software'] !== NULL) {
			$values[s("Logiciel")] = [encode($eDocument['software']), NULL];
		}

		$h = '<h3>'.s("Lecture").'</h3>';

		if($known === FALSE) {
			$h .= '<div class="util-block-info">'.s("Ce document a été lu avant que le registre ne garde ce qui est lu. Il ne compte ni comme corrigé ni comme juste.").'</div>';
		}

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Champ").'</th>';
					if($known) {
						$h .= '<th>'.s("Lu").'</th>';
					}
					$h .= '<th>'.s("Aujourd'hui").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($values as $label => [$current, $read]) {

					// Ce que le registre ne garde pas de la lecture ne change pas après elle : le type, le rapport, le logiciel
					$read ??= $current;

					$changed = ($known and $read !== $current and $read !== '');

					$h .= '<tr>';
						$h .= '<td>'.$label.'</td>';
						if($known) {
							$h .= '<td>'.($changed ? '<s class="color-muted">'.$read.'</s>' : $read).'</td>';
						}
						$h .= '<td>'.($changed ? '<b>'.$current.'</b>' : $current).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getDate(?string $date): string {
		return ($date === NULL) ? \util\TextUi::none() : \util\DateUi::numeric($date, \util\DateUi::DATE);
	}

	protected function getMoney(?float $amount): string {
		return ($amount === NULL) ? \util\TextUi::none() : \util\TextUi::money($amount);
	}

	protected function getNumber(?int $number): string {
		return ($number === NULL) ? \util\TextUi::none() : \util\TextUi::number($number);
	}

	/**
	 * Les doutes figés à la lecture d'un ticket de balance (T-4). L'écart se chiffre par les valeurs lues,
	 * que le registre garde ; les autres doutes ne gardent que leur nature.
	 */
	protected function getDoubts(ExternalRegister $eExternalRegister): string {

		if($eExternalRegister['doubts']->get() === 0) {
			return '';
		}

		$texts = [];

		if($eExternalRegister['doubts']->value(ExternalRegister::AMOUNT_GAP)) {
			$texts[] = s("Les articles lus font {amount} alors que le ticket indique {total}.", [
				'amount' => \util\TextUi::money($eExternalRegister['readAmountLines']),
				'total' => \util\TextUi::money($eExternalRegister['readAmountIncludingVat']),
			]);
		}

		if($eExternalRegister['doubts']->value(ExternalRegister::REMAINDER)) {
			$texts[] = s("La lecture a complété les articles d'un article divers pour atteindre le total.");
		}

		if($eExternalRegister['doubts']->value(ExternalRegister::NUMBERS)) {
			$texts[] = s("Les numéros des articles ne se suivent pas.");
		}

		if($eExternalRegister['doubts']->value(ExternalRegister::WEIGHT)) {
			$texts[] = s("Des articles pesés ont été lus sans quantité.");
		}

		if($eExternalRegister['doubts']->value(ExternalRegister::VAT_GAP)) {
			$texts[] = s("La TVA imprimée ne tombe pas juste.");
		}

		$h = '<div class="util-block-danger mt-2">';
			$h .= '<h4>'.s("Doutes à la lecture").'</h4>';
			foreach($texts as $text) {
				$h .= '<p>'.$text.'</p>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les articles comme dans la fiche de la structure (`LineUi::getImported()`), sans colonne d'état.
	 * Une ligne lue retirée reste à sa place, sans son libellé, que le registre ne garde pas (f1b).
	 */
	protected function getLines(\external\Document $eDocument, array $rows, \Collection $cUnit): string {

		if($rows === []) {
			return '';
		}

		$invoice = ($eDocument['type'] === \external\Document::INVOICE);

		$h = \main\DesignUi::getTitle('h3', s("Articles").'  '.\main\DesignUi::getCounter($eDocument['cLine']->count()), class: 'mt-2');

		$h .= '<div class="stick-xs">';
			$h .= '<table class="tr-even external-line-table">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.($invoice ? s("Sur la facture") : s("Sur le ticket")).'</th>';
						if($invoice === FALSE) {
							$h .= '<th class="text-end hide-xs-down">'.s("Quantité").'</th>';
						}
						if($eDocument->isOrder() === FALSE) {
							$h .= '<th class="text-end">'.s("Montant").'</th>';
						}
						$h .= '<th>'.s("Produit").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';
					foreach($rows as $row) {
						$h .= $this->getLineRow($eDocument, $row, $cUnit);
					}
				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	protected function getLineRow(\external\Document $eDocument, array $row, \Collection $cUnit): string {

		$invoice = ($eDocument['type'] === \external\Document::INVOICE);

		$eLine = $row['eLine'];
		$read = $row['read'];

		if($row['state'] === 'removed') {

			$number = encode($read['number'] ?? '');
			$label = s("Ligne lue, retirée par la structure");

			$quantity = '<s>'.$this->getQuantityRead($read, $cUnit).'</s>';
			$amount = $eDocument->isOrder() ? '' : '<s>'.\util\TextUi::money($read['amount']).'</s>';
			$product = s("Retirée");

			$class = 'color-muted';

		} else {

			$number = encode($eLine['number'] ?? '');
			$label = encode($eLine['label']);

			$quantity = \external\LineUi::getQuantity($eLine);
			$amount = $eDocument->isOrder() ? '' : \util\TextUi::money($eLine['amountIncludingVat']);

			if($row['state'] === 'corrected') {

				$quantityRead = $this->getQuantityRead($read, $cUnit);
				$amountRead = $eDocument->isOrder() ? '' : \util\TextUi::money($read['amount']);

				if($quantityRead !== $quantity) {
					$quantity = '<s class="color-muted">'.$quantityRead.'</s> '.$quantity;
				}

				if($amountRead !== $amount) {
					$amount = '<s class="color-muted">'.$amountRead.'</s> '.$amount;
				}

			}

			$product = match($row['state']) {
				'corrected' => s("Corrigée"),
				'added' => s("Ajoutée"),
				'same' => $this->getProduct($eDocument, $eLine),
			};

			$class = '';

		}

		$h = '<tr'.($class === '' ? '' : ' class="'.$class.'"').'>';

			if($invoice) {
				$h .= '<td>'.$label.'</td>';
			} else {
				$h .= '<td>';
					$h .= '<div class="external-line-ticket">';
						$h .= '<span class="external-line-number">'.$number.'</span>';
						$h .= '<span>'.$label.'</span>';
					$h .= '</div>';
				$h .= '</td>';
				$h .= '<td class="text-end external-line-figure hide-xs-down">'.$quantity.'</td>';
			}

			if($eDocument->isOrder() === FALSE) {
				$h .= '<td class="text-end external-line-figure">'.$amount.'</td>';
			}
			$h .= '<td class="external-line-product">'.$product.'</td>';

		$h .= '</tr>';

		return $h;

	}

	protected function getQuantityRead(array $read, \Collection $cUnit): string {

		$eLine = new \external\Line([
			'quantity' => $read['quantity'],
			'unit' => ($read['unit'] !== NULL and $cUnit->offsetExists($read['unit'])) ? $cUnit[$read['unit']] : new \product\Unit(),
			'unitPrinted' => NULL,
		]);

		return \external\LineUi::getQuantity($eLine);

	}

	// Le produit vendu, ou sur un document à importer celui que la structure se voit proposer, vide sans proposition
	protected function getProduct(\external\Document $eDocument, \external\Line $eLine): string {

		if($eLine['free']) {
			return \Asset::icon('dash-circle').' '.s("Sans référence de produit");
		}

		$eProduct = $eLine['product']->notEmpty() ? $eLine['product'] : ($eDocument['suggestions'][$eLine['position']] ?? new \product\Product());

		if($eProduct->empty()) {
			return '';
		}

		return encode($eProduct->getName());

	}

	protected function getDeducted(\external\Document $eDocument, Sale $eSale): string {

		$h = '<h3 class="mt-2">'.s("Déjà importé").'</h3>';

		$h .= '<table class="tr-even">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '<th>'.s("Vente").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';
				foreach($eDocument['cDocumentDeducted'] as $eDocumentDeducted) {
					$h .= '<tr>';
						$h .= '<td>'.\util\DateUi::numeric($eDocumentDeducted['documentDate'], \util\DateUi::DATE).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($eDocumentDeducted['amountIncludingVat']).'</td>';
						$h .= '<td>'.($eDocumentDeducted['sale']->empty() ? '<span class="color-muted">'.s("Supprimée").'</span>' : s("Vente n°{value}", $eDocumentDeducted['sale']['document'])).'</td>';
					$h .= '</tr>';
				}
				if($eSale->notEmpty()) {
					$h .= '<tr class="tr-bold">';
						$h .= '<td class="text-end">'.s("Total de la vente").'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($eSale['priceIncludingVat']).'</td>';
						$h .= '<td></td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * Ce que la structure a fait du document : la vente, son client, ses règlements et ses avoirs, et ce
	 * qui reste des lignes, associé ou non à un produit.
	 */
	protected function getOutcome(ExternalRegister $eExternalRegister, \external\Document $eDocument, Sale $eSale): string {

		$h = '';

		if($eExternalRegister['status'] === ExternalRegister::SALE_DELETED) {
			$h .= '<dt>'.s("Vente").'</dt>';
			$h .= '<dd>'.s("Supprimée").'</dd>';
		} else if($eSale->notEmpty()) {

			$h .= '<dt>'.s("Vente").'</dt>';
			$h .= '<dd>'.s("n°{value}", $eSale['document']).'</dd>';

			$h .= '<dt>'.s("Client").'</dt>';
			$h .= '<dd>'.$this->getCustomer($eSale).'</dd>';

			$h .= '<dt>'.s("Total").'</dt>';
			$h .= '<dd>'.\util\TextUi::money($eSale['priceIncludingVat']).'</dd>';

			$h .= '<dt>'.s("Règlements").'</dt>';
			$h .= '<dd>'.$this->getPayments($eSale).'</dd>';

			$h .= '<dt>'.s("Avoirs").'</dt>';
			$h .= '<dd>'.($eSale['cSaleCredit']->empty() ? s("Aucun") : implode(', ', $eSale['cSaleCredit']->makeArray(fn(Sale $eSaleCredit) => s("n°{value} de {amount}", ['value' => $eSaleCredit['document'], 'amount' => \util\TextUi::money($eSaleCredit['priceIncludingVat'])])))).'</dd>';

		}

		$products = $this->getProducts($eExternalRegister, $eDocument);

		if($products !== '') {
			$h .= '<dt>'.s("Produits").'</dt>';
			$h .= '<dd>'.$products.'</dd>';
		}

		return ($h === '') ? '' : '<dl class="util-presentation util-presentation-1">'.$h.'</dl>';

	}

	protected function getPayments(Sale $eSale): string {

		if($eSale['cPayment']->empty()) {
			return s("Non payée");
		}

		$payments = [];

		foreach($eSale['cPayment'] as $ePayment) {
			$payments[] = s("{method} {amount}", ['method' => encode($ePayment['method']['name']), 'amount' => \util\TextUi::money($ePayment['amountIncludingVat'])]);
		}

		return implode(', ', $payments);

	}

	protected function getProducts(ExternalRegister $eExternalRegister, \external\Document $eDocument): string {

		$cLine = $eDocument['cLine'];

		if(
			$cLine->empty() or
			in_array($eExternalRegister['status'], ExternalRegisterLib::STATUSES_WITH_LINES, TRUE) === FALSE
		) {
			return '';
		}

		$items = [];

		$product = $eDocument['linesProduct'];
		$free = $eDocument['linesFree'];
		$open = $cLine->count() - $product - $free;

		if($product > 0) {
			$items[] = p("{value} ligne associée à un produit", "{value} lignes associées à un produit", $product);
		}

		if($free > 0) {
			$items[] = p("{value} ligne sans référence de produit", "{value} lignes sans référence de produit", $free);
		}

		if($open > 0) {
			$items[] = p("{value} ligne pas encore associée", "{value} lignes pas encore associées", $open);
		}

		return implode(', ', $items);

	}

	/**
	 * Les dates de la vie du document, tenues par le registre. Une date absente ne s'écrit pas.
	 */
	protected function getDates(ExternalRegister $eExternalRegister): string {

		$date = fn(string $value) => s("le {value}", \util\DateUi::numeric($value, \util\DateUi::DATE_HOUR_MINUTE));

		$dates = [];

		$dates[s("Déposé")] = $eExternalRegister['depositedBy']->empty() ?
			$date($eExternalRegister['depositedAt']) :
			s("le {date} par {user}", ['date' => \util\DateUi::numeric($eExternalRegister['depositedAt'], \util\DateUi::DATE_HOUR_MINUTE), 'user' => $this->getUserLink($eExternalRegister['depositedBy'])]);

		if($eExternalRegister['readAt'] !== NULL) {
			$dates[s("Lu")] = $date($eExternalRegister['readAt']);
		}

		$label = match($eExternalRegister['status']) {
			ExternalRegister::IMPORTED, ExternalRegister::CREDITED => s("Importé"),
			ExternalRegister::ABANDONED => s("Abandonné"),
			ExternalRegister::REFUSED => s("Refusé"),
			ExternalRegister::SALE_DELETED => s("Vente supprimée"),
			default => NULL,
		};

		// Une date de statut égale au dépôt n'est pas connue (ExternalRegisterLib::synchronizeStructure())
		if(
			$label !== NULL and
			$eExternalRegister['statusAt'] !== $eExternalRegister['depositedAt']
		) {
			$dates[$label] = $date($eExternalRegister['statusAt']);
		}

		if($eExternalRegister['filesErasedAt'] !== NULL) {
			$dates[s("Fichiers effacés")] = $date($eExternalRegister['filesErasedAt']);
		}

		if($eExternalRegister['deletedAt'] !== NULL) {
			$dates[s("Effacé")] = $date($eExternalRegister['deletedAt']);
		}

		$h = '';

		foreach($dates as $label => $value) {
			$h .= '<dt>'.$label.'</dt>';
			$h .= '<dd>'.$value.'</dd>';
		}

		return $h;

	}

	/**
	 * Toutes les pages, servies par la fiche et non par les adresses de la structure, dont
	 * l'administrateur n'est pas membre : le PDF dans une `iframe`, les photos en grand, chacune s'ouvrant
	 * seule. Des fichiers effacés laissent leur place, avec leur date (T-10).
	 */
	protected function getFiles(ExternalRegister $eExternalRegister, \external\Document $eDocument): string {

		if($eDocument['cFile']->empty()) {

			$h = '<div class="util-preview util-preview-photo util-preview-erased">';
				$h .= '<div class="util-empty"><p>';
					$h .= ($eExternalRegister['filesErasedAt'] === NULL) ?
						s("Fichiers effacés") :
						s("Fichiers effacés le {date}", ['date' => \util\DateUi::numeric($eExternalRegister['filesErasedAt'], \util\DateUi::DATE)]);
				$h .= '</p></div>';
			$h .= '</div>';

			return $h;

		}

		$eFileFirst = $eDocument['cFile']->first();

		if($eFileFirst['type'] === \external\File::PDF) {

			$h = '<div class="util-preview util-preview-pdf">';
				$h .= '<iframe src="'.self::urlFile($eExternalRegister, $eFileFirst).'"></iframe>';
			$h .= '</div>';
			$h .= '<p class="mt-1"><a href="'.self::urlFile($eExternalRegister, $eFileFirst).'" target="_blank">'.\Asset::icon('file-pdf').' '.(($eDocument['number'] === NULL) ? s("PDF") : s("N°{value}", encode($eDocument['number']))).'</a></p>';

			return $h;

		}

		// Une feuille AmapJ ne s'affiche pas dans le navigateur, qui la télécharge
		if($eFileFirst['type'] === \external\File::XLS) {
			return '<p><a href="'.self::urlFile($eExternalRegister, $eFileFirst).'" target="_blank">'.\Asset::icon('file-spreadsheet').' '.s("Fichier Excel").'</a></p>';
		}

		$h = '';

		foreach($eDocument['cFile'] as $eFile) {
			$h .= \main\DesignUi::getPreviewsItem('<img src="'.self::urlFile($eExternalRegister, $eFile).'" loading="lazy"/>', s("Photo {value}", $eFile['position'] + 1), url: self::urlFile($eExternalRegister, $eFile));
		}

		return \main\DesignUi::getPreviews($h, TRUE);

	}

	protected static function getDoubtName(string $doubt): string {

		return match($doubt) {
			'amount' => s("Écart au total"),
			'remainder' => s("Divers ajouté"),
			'numbers' => s("Numéros dans le désordre"),
			'weight' => s("Article pesé sans quantité"),
			'vat' => s("TVA qui ne tombe pas juste"),
			'value' => s("Valeur corrigée"),
			'lines' => s("Ligne corrigée"),
		};

	}

	protected static function getFieldName(string $property): string {

		return match($property) {
			'amountIncludingVat' => s("Montant"),
			'vat' => s("TVA"),
			'date' => s("Date"),
			'cash' => s("Espèces"),
			'nonCash' => s("Autres règlements"),
			'tickets' => s("Tickets"),
		};

	}

	public static function urlDocument(ExternalRegister $eExternalRegister): string {
		return self::URL_DOCUMENT.'?id='.$eExternalRegister['id'].'&origin='.urlencode(LIME_REQUEST);
	}

	public static function urlFile(ExternalRegister $eExternalRegister, \external\File $eFile): string {
		return self::URL_DOCUMENT.':file?id='.$eExternalRegister['id'].'&file='.$eFile['id'];
	}

	public static function p(string $property): \PropertyDescriber {

		$d = ExternalRegister::model()->describer($property, [
			'status' => s("Statut"),
		]);

		switch($property) {

			case 'status' :
				$d->values = [
					ExternalRegister::READING => s("En lecture"),
					ExternalRegister::UNREADABLE => s("Illisible"),
					ExternalRegister::FAILED => s("Lecture interrompue"),
					ExternalRegister::REFUSED => s("Refusé"),
					ExternalRegister::READ => s("À importer"),
					ExternalRegister::ABANDONED => s("Abandonné"),
					ExternalRegister::IMPORTED => s("Importé"),
					ExternalRegister::CREDITED => s("Corrigé par un avoir"),
					ExternalRegister::SALE_DELETED => s("Vente supprimée"),
					ExternalRegister::DELETED => s("Effacé"),
				];
				break;

		}

		return $d;

	}

}
?>
