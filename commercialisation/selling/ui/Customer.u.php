<?php
namespace selling;

class CustomerUi {

	public function __construct() {

		\Asset::css('selling', 'customer.css');
		\Asset::js('selling', 'customer.js');

	}

	public static function link(Customer $eCustomer, bool $newTab = FALSE): string {
		if($eCustomer->empty()) {
			return encode($eCustomer->getName());
		} else {
			return '<a href="'.self::url($eCustomer).'" '.($newTab ? 'target="_blank"' : '').'>'.encode($eCustomer->getName()).'</a>';
		}
	}

	public static function getBadge(Customer $eCustomer): string {
		return '<a href="'.self::url($eCustomer).'" class="btn btn-sm btn-outline-'.$eCustomer['type'].'">'.encode($eCustomer['number']).'</a>';
	}

	public static function getCategory(Customer $eCustomer): string {

		return match($eCustomer['type']) {

			Customer::PRO => self::getCategories()[Customer::PRO],
			Customer::PRIVATE => match($eCustomer['destination']) {
				Customer::INDIVIDUAL => self::getCategories()[Customer::PRIVATE],
				Customer::COLLECTIVE => self::getCategories()[Customer::COLLECTIVE]
			}

		};

	}

	public static function getType(Customer|Sale|CustomerGroup $eCustomer): string {

		return match($eCustomer['type']) {

			Customer::PRO => self::getCategories()[Customer::PRO],
			Customer::PRIVATE => self::getCategories()[Customer::PRIVATE]

		};

	}

	public static function getCategories(): array {

		return [
			Customer::PRO => s("Professionnel"),
			Customer::PRIVATE => s("Particulier"),
			Customer::COLLECTIVE => s("Point de vente")
		];

	}

	public static function getCircle(Customer $eCustomer, ?string $size = NULL): string {

		\Asset::css('selling', 'customer.css');

		$eCustomer->expects(['color']);

		if($eCustomer['color'] !== NULL) {
			return '<div class="customer-circle" style="background-color: '.($eCustomer['color'] ?? 'var(--muted)').'; '.($size ? 'width: '.$size.'; height: '.$size.';' : '').'"></div>';
		} else {
			return '';
		}

	}

	public static function url(Customer $eCustomer): string {

		$eCustomer->expects(['id']);

		return '/client/'.$eCustomer['id'];

	}

	public static function getTaxes(string $type): string {

		return match($type) {
			Customer::PRIVATE => s("TTC"),
			Customer::PRO => s("HT"),
		};

	}

	public function query(\PropertyDescriber $d, bool $multiple = FALSE) {

		$d->prepend = \Asset::icon('person-bounding-box');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Tapez un nom de client");
		$d->multiple = $multiple;
		$d->wrapper = 'customer';

		$d->autocompleteUrl = '/selling/customer:query';
		$d->autocompleteResults = function(Customer $e) {
			return self::getAutocomplete($e);
		};

	}

	public static function getAutocomplete(Customer $eCustomer): array {

		\Asset::css('media', 'media.css');

		$item = '<div data-destination="'.$eCustomer['destination'].'" data-type="'.$eCustomer['type'].'">'.encode($eCustomer->getName()).'<br/><small class="color-muted">'.self::getCategory($eCustomer).'</small></div>';

		return [
			'value' => $eCustomer['id'],
			'name' => $eCustomer->getName(),
			'discount' => $eCustomer['discount'],
			'type' => $eCustomer['type'],
			'itemHtml' => $item,
			'itemText' => $eCustomer['name'].' / '.$eCustomer->getTextCategory(short: TRUE),
		] + (POST('withAdministrative', 'bool', FALSE) ? ['siret' => $eCustomer['siret'], 'vatNumber' => $eCustomer['vatNumber']] : []);

	}

	public static function getAutocompleteCreate(\structure\Structure $eStructure, ?string $origin = NULL): array {

		return [
			'type' => 'link',
			'link' => '/selling/customer:create?structure='.$eStructure['id'].($origin === NULL ? '' : '&origin='.urlencode($origin)),
			'itemHtml' => self::getAutocompleteCreateItem()
		];

	}

	public static function getAutocompleteCreateItem(): string {

		$item = \Asset::icon('plus-circle');
		$item .= '<div>'.s("Ajouter un nouveau client").'</div>';

		return $item;

	}

	public static function getPanelHeader(Customer $eCustomer): string {

		return encode($eCustomer->getName());

	}

	/**
	 * La recherche de la liste des clients, dans sa tête, sous les noms que la page lit et que des adresses
	 * gardées portent encore. Le groupe voyage par son id (`getSearchQuery()`). La catégorie n'en est pas : elle
	 * vient des tuiles (`getFigures()`) et voyage dans `$url`, que chaque jeton et l'effacement reprennent.
	 */
	public function getOmnibox(\Search $search, string $url, int $count): string {

		return \main\OmniboxUi::getFromSearch(
			self::getSearchQuery($search),
			self::getSearchFields($search),
			$url,
			placeholder: s("Nom, groupe, e-mail..."),
			count: p("{value} client", "{value} clients", $count)
		);

	}

	public static function getSearchQuery(\Search $search): \Search {

		return new \Search([
			'name' => $search->get('name'),
			'group' => $search->get('group')->empty() ? NULL : $search->get('group')['id'],
			'email' => $search->get('email'),
			// Les clients actifs sont la liste par défaut, que l'omnibox ne dit pas par un jeton.
			'status' => ($search->get('status') === Customer::INACTIVE) ? Customer::INACTIVE : NULL,
		]);

	}

	public static function getSearchFields(\Search $search): array {

		$fields = [
			['name' => 'name', 'group' => s("Nom"), 'text' => s("Clients nommés {value}", '{value}')],
		];

		$cCustomerGroup = $search->get('cCustomerGroup');

		if($cCustomerGroup->notEmpty()) {

			$groups = $cCustomerGroup->makeArray(function(CustomerGroup $eCustomerGroup, &$key) {
				$key = $eCustomerGroup['id'];
				return $eCustomerGroup['name'];
			});

			// Les groupes en puces à la couleur de leur marque dans la liste : une structure en a rarement plus d'une poignée.
			$fields[] = [
				'name' => 'group',
				'group' => s("Groupe"),
				'values' => $groups,
				'tokens' => array_map(fn(string $name) => s("Groupe {value}", $name), $groups),
				'chips' => TRUE,
				'colors' => $cCustomerGroup->makeArray(function(CustomerGroup $eCustomerGroup, &$key) {
					$key = $eCustomerGroup['id'];
					return $eCustomerGroup['color'];
				}),
			];

		}

		$fields[] = ['name' => 'email', 'group' => s("E-mail"), 'text' => s("E-mail contenant {value}", '{value}')];

		$fields[] = ['name' => 'status', 'group' => s("État"), 'values' => [Customer::INACTIVE => s("Désactivés")], 'chips' => TRUE];

		return $fields;

	}

	/**
	 * Les catégories de clients en tuiles chiffrées sous la tête de la liste, à la place des onglets par type : une tuile
	 * par catégorie qui compte des clients actifs. La vue ne l'appelle que si plus d'une en compte. La tuile choisie
	 * ramène à la liste entière.
	 */
	public function getFigures(\structure\Structure $eStructure, array $counts, ?string $category): string {

		$labels = [
			Customer::PRIVATE => s("Particuliers"),
			Customer::PRO => s("Professionnels"),
			Customer::COLLECTIVE => s("Points de vente"),
		];

		$url = \structure\StructureUi::urlSellingCustomersAll($eStructure);

		$figures = [];

		foreach($labels as $key => $label) {

			if($counts[$key] === 0) {
				continue;
			}

			$selected = ($category === $key);

			$figures[] = \main\DesignUi::getFigure((string)$counts[$key], $label, $selected ? $url : $url.'?category='.$key, $selected ? 'selected' : '', labelTop: TRUE);

		}

		return \main\DesignUi::getFigures($figures, 'mb-2');

	}

	/**
	 * La liste vide d'une structure dont tous les clients sont désactivés : elle mène vers eux, comme la famille État
	 * de la recherche.
	 */
	public function getEmptyInactive(\structure\Structure $eStructure): string {

		$h = '<div class="util-empty">';
			$h .= s("Tous vos clients sont désactivés.").' ';
			$h .= '<a href="'.\structure\StructureUi::urlSellingCustomersAll($eStructure).'?status='.Customer::INACTIVE.'">'.s("Voir les clients désactivés").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La liste des clients, sur le socle de la liste des factures (`InvoiceUi::getList()`) : une carte par client au
	 * téléphone, qu'un glissé ouvre sur ses gestes (`getSwipe()`), un rang qui ouvre la fiche au bureau, avec sa roue.
	 * La catégorie se lit par la teinte du numéro quand la structure en a plusieurs (`$tint`), le groupe et l'état par
	 * une marque sous le nom, sauf quand la recherche les dit déjà pour tous les rangs.
	 */
	public function getList(\structure\Structure $eStructure, \Collection $cCustomer, \Collection $cCustomerGroup, \Search $search = new \Search(), array $hide = [], ?int $page = NULL, bool $tint = FALSE) {

		if($cCustomer->empty()) {
			return '<div class="util-empty">'.s("Il n'y a aucun client à afficher.").'</div>';
		}

		$year = \Clock::year();

		$assertWrite = $cCustomer->first()->assertWrite();

		$columns = [
			'wallet' => (in_array('wallet', $hide) === FALSE and $eStructure->conf(\structure\Feature::class)['hasWallet'] and $search->get('category') !== Customer::PRO),
			'sales' => (in_array('sales', $hide) === FALSE),
			'actions' => (in_array('actions', $hide) === FALSE),
		];

		$h = '<table class="tr-even util-table-stack util-list-cards util-list-cards-surface util-list-cards-spaced util-list-cards-value-regular customer-list-table" data-batch="#batch-customer"'.($search->get('status') === Customer::INACTIVE ? ' data-status="'.Customer::INACTIVE.'"' : '').'>';

			$h .= '<thead>';

				if($columns['sales']) {
					$h .= '<tr class="util-table-groups">';
						$h .= '<th colspan="'.(2 + (int)$assertWrite + (int)$columns['wallet']).'"></th>';
						$h .= '<th colspan="2" class="util-table-group-band util-table-group-rule">'.s("Ventes").'</th>';
						$h .= '<th colspan="'.(2 + (int)$columns['actions']).'" class="util-table-group-rule"></th>';
					$h .= '</tr>';
				}

				$h .= '<tr>';
					if($assertWrite) {
						$h .= '<th class="td-checkbox">';
							$h .= '<label>';
								$h .= '<input type="checkbox" class="batch-all" onclick="Customer.toggleSelection(this)"/>';
							$h .= '</label>';
						$h .= '</th>';
					}
					$h .= '<th class="hide-sm-down">'.$search->linkSort('id', s("Numéro")).'</th>';
					$h .= '<th>'.$search->linkSort('lastName', s("Client")).'</th>';
					if($columns['wallet']) {
						$h .= '<th class="text-end">'.$search->linkSort('wallet', s("Cagnotte"), SORT_DESC).'</th>';
					}
					if($columns['sales']) {
						$h .= '<th class="text-end util-unit util-table-group-rule">'.$year.'</th>';
						$h .= '<th class="text-end util-unit">'.($year - 1).'</th>';
					}
					$h .= '<th'.($columns['sales'] ? ' class="util-table-group-rule"' : '').'>'.s("Contact").'</th>';
					if($columns['actions']) {
						$h .= '<th class="td-min-content"></th>';
					}
					$h .= '<th class="td-min-content"></th>';
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody '.\main\DesignUi::getListPress().'>';
				foreach($cCustomer as $eCustomer) {
					$h .= $this->getListRow($eCustomer, $search, $columns, $assertWrite, $tint);
				}
			$h .= '</tbody>';

		$h .= '</table>';

		if($cCustomer->getFound() !== NULL and $page !== NULL) {
			$h .= \util\TextUi::pagination($page, $cCustomer->getFound() / \selling\CustomerLib::NUMBER);
		}

		if($assertWrite) {
			$h .= $this->getBatch($eStructure, $cCustomerGroup);
		}

		return $h;

	}

	/**
	 * Un rang qui ouvre la fiche du client. Ce que la recherche dit pour tous les rangs, le groupe choisi ou l'état
	 * désactivé, ne se répète pas sur chacun.
	 */
	protected function getListRow(Customer $eCustomer, \Search $search, array $columns, bool $withCheckbox, bool $tint): string {

		$isActive = ($eCustomer['status'] === Customer::ACTIVE);

		$h = '<tr id="customer-'.$eCustomer['id'].'" class="util-table-row-open'.($isActive ? '' : ' tr-disabled').'">';

			if($withCheckbox) {
				$h .= '<td class="td-checkbox">';
					if($eCustomer->assertWrite()) {
						$h .= '<label>';
							$h .= '<input type="checkbox" name="batch[]" value="'.$eCustomer['id'].'" oninput="Customer.changeSelection()" data-batch="'.implode(' ', $this->getListBatch($eCustomer)).'"/>';
						$h .= '</label>';
					}
				$h .= '</td>';
			}

			$number = $this->getListNumber($eCustomer, $tint);

			$h .= '<td class="td-min-content hide-sm-down">'.$number.'</td>';

			$marks = [];

			$eCustomerGroupSearched = $search->get('group');

			foreach($eCustomer['cGroup?']() as $eCustomerGroup) {
				if($eCustomerGroupSearched?->notEmpty() and $eCustomerGroup->is($eCustomerGroupSearched)) {
					continue;
				}
				$eCustomerGroup['structure'] = $eCustomer['structure'];
				$marks[] = CustomerGroupUi::link($eCustomerGroup, 'customer-list-group');
			}

			if($columns['actions'] and $eCustomer['invite']->notEmpty()) {
				$marks[] = '<span class="color-muted">'.s("invitation envoyée").'</span>';
			}

			// L'état en dernier, là où la réponse de `doUpdateStatus` le pose (view/customer.v.php).
			if($isActive === FALSE and $search->get('status') !== Customer::INACTIVE) {
				$marks[] = self::getStatusBadge();
			}

			$h .= '<td class="td-fill util-list-subject">';
				$h .= '<div>';
					if($eCustomer['color']) {
						$h .= self::getCircle($eCustomer).' ';
					}
					$h .= encode($eCustomer->getName());
					if($eCustomer['user']->notEmpty()) {
						$h .= ' '.\Asset::icon('person-circle');
					}
				$h .= '</div>';
				$h .= '<div class="badges customer-list-marks">';
					$h .= '<span class="hide-md-up">'.$number.'</span>'; // second rendu du numéro, dont la colonne part au téléphone : il passe devant les marques, dans la cellule du client
					$h .= implode('', $marks);
				$h .= '</div>';
			$h .= '</td>';

			// Une cagnotte ou des ventes absentes se marquent du tiret cadratin de `\util\TextUi::none()`, demandé le
			// 2026-12-01 pour cette liste, comme le tableau du prévisionnel (`ForecastUi::getNone()`).
			$none = \util\TextUi::none();

			if($columns['wallet']) {
				// Au téléphone, la cagnotte passe sur la seconde rangée de la carte, nommée par son libellé, sauf quand le client n'en a pas.
				if($eCustomer['wallet'] !== NULL) {
					$h .= '<td class="text-end" data-label="'.s("Cagnotte").'">';
						$h .= '<a href="'.self::url($eCustomer).'?tab=wallet" class="btn btn-sm btn-outline-primary">'.\util\TextUi::money($eCustomer['wallet']).'</a>';
					$h .= '</td>';
				} else {
					$h .= '<td class="text-end util-table-stack-table-only">'.$none.'</td>';
				}
			}

			if($columns['sales']) {

				$eSaleTotal = $eCustomer['eSaleTotal'];

				// Au téléphone, la bande « Ventes » part avec le thead : le libellé de la valeur dit son groupe. Un client sans
				// vente de l'année n'en montre rien sur sa carte, comme la cagnotte, demandé le 2026-12-01.
				if($eSaleTotal->notEmpty() and $eSaleTotal['year']) {
					$h .= '<td class="text-end util-unit util-table-stack-action util-table-stack-action-text util-table-group-rule" data-label="'.s("Ventes {value}", \Clock::year()).'">';
						$h .= '<b class="font-xl">'.\util\TextUi::money($eSaleTotal['year'], precision: 0).'</b>';
					$h .= '</td>';
				} else {
					$h .= '<td class="text-end util-unit util-table-stack-table-only util-table-group-rule">'.$none.'</td>';
				}

				$h .= '<td class="text-end util-unit util-table-stack-table-only color-muted" data-label="'.s("Ventes {value}", \Clock::year() - 1).'">';
					$h .= ($eSaleTotal->notEmpty() and $eSaleTotal['yearBefore']) ? \util\TextUi::money($eSaleTotal['yearBefore'], precision: 0) : $none;
				$h .= '</td>';

			}

			$h .= '<td class="util-table-stack-table-only customer-list-contact'.($columns['sales'] ? ' util-table-group-rule' : '').'">';
				$h .= $this->getContact($eCustomer);
			$h .= '</td>';

			if($columns['actions']) {

				$h .= '<td class="text-end td-min-content util-table-stack-table-only">';
					$h .= $this->getUpdate($eCustomer, 'btn-sm btn-color-primary');
				$h .= '</td>';

				$h .= \main\DesignUi::getListSwipe($this->getSwipe($eCustomer));

			}

			// Le chevron clôt le rang à toutes les largeurs ; la carte du téléphone le remonte à côté du montant (component.css).
			$h .= '<td class="td-min-content util-table-stack-action">';
				$h .= '<a href="'.self::url($eCustomer).'" class="util-link-cover">'.\Asset::icon('chevron-right').'</a>';
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	protected function getListBatch(Customer $eCustomer): array {

		$batch = [];

		if($eCustomer['status'] === Customer::INACTIVE) {
			$batch[] = 'not-active';
		}

		if($eCustomer->isCollective()) {
			$batch[] = 'not-group';
		}

		if($eCustomer->isPrivate()) {
			$batch[] = 'not-pro';
		}

		if($eCustomer->isPro()) {
			$batch[] = 'not-private';
		}

		return $batch;

	}

	/**
	 * Le numéro en pastille, sur le modèle de celui d'une facture (`InvoiceUi::getListNumber()`). Teinté, il dit la
	 * catégorie, un point de vente prenant celle des particuliers. Il n'a pas de lien : le chevron ouvre déjà la fiche,
	 * et un second lien vers elle ferait un second arrêt de Tab dans le rang. btn-readonly laisse la pastille sous le
	 * lien qui couvre le rang, qui reçoit son clic.
	 */
	protected function getListNumber(Customer $eCustomer, bool $tint): string {
		return '<span class="btn btn-sm btn-outline-number btn-readonly'.($tint ? ' customer-list-number-'.$eCustomer['type'] : '').'">'.encode($eCustomer['number']).'</span>';
	}

	public static function getStatusBadge(): string {
		return '<span class="badge badge-neutral customer-list-status">'.s("Désactivé").'</span>';
	}

	/**
	 * Les gestes que le glissé découvre sous la carte, au téléphone, à la place de la roue : l'état, puis pour un client
	 * actif la vente et la modification, que la roue porte aussi. Les autres gestes de la roue restent sur la fiche.
	 */
	public function getSwipe(Customer $eCustomer): string {

		$h = '';

		if($eCustomer->assertUpdateStatus()) {
			$h .= $this->getSwipeStatus($eCustomer);
		}

		if($eCustomer['status'] === Customer::ACTIVE and $eCustomer->assertWrite()) {
			$h .= \main\DesignUi::getListSwipeAction('plus-circle', s("Saisir une vente"), 'secondary', 'href="/selling/sale:create?structure='.$eCustomer['structure']['id'].'&customer='.$eCustomer['id'].'"');
			$h .= \main\DesignUi::getListSwipeAction('pencil-fill', s("Modifier"), 'secondary', 'href="/selling/customer:update?id='.$eCustomer['id'].'"');
		}

		return $h;

	}

	/**
	 * Le geste d'état du plateau, que la réponse de `doUpdateStatus` remplace : il ne lit que `id` et `status`.
	 */
	public function getSwipeStatus(Customer $eCustomer): string {

		$isActive = ($eCustomer['status'] === Customer::ACTIVE);

		$attributes = 'id="customer-swipe-status-'.$eCustomer['id'].'" data-ajax="/selling/customer:doUpdateStatus" post-id="'.$eCustomer['id'].'" post-status="'.($isActive ? Customer::INACTIVE : Customer::ACTIVE).'"';

		return $isActive ?
			\main\DesignUi::getListSwipeAction('toggle-off', s("Désactiver"), 'primary', $attributes) :
			\main\DesignUi::getListSwipeAction('toggle-on', s("Activer"), 'success', $attributes);

	}

	/**
	 * Les coordonnées d'un client, pour la colonne de la liste et la rangée de la fiche. La fiche passe le contact
	 * e-mail (`$eContact`), dont l'adresse vérifiée ou bloquée se lit par une marque.
	 */
	protected function getContact(Customer $eCustomer, \mail\Contact $eContact = new \mail\Contact()): string {

		$h = '';

		if($eCustomer['contactName']) {
			$h .= '<div class="util-with-icon">';
				$h .= \Asset::icon('person-vcard').'<span>'.encode($eCustomer['contactName']).'</span>';
			$h .= '</div>';
		}
		if($eCustomer['email']) {
			$h .= '<div class="util-with-icon">';
				$h .= \Asset::icon('at').'<span>'.encode($eCustomer['email']);
				if($eContact->isEmailValid()) {
					$h .= ' <span class="color-secondary">'.\Asset::icon('check-circle-fill').'</span>';
				} else if($eContact->isEmailBlocked()) {
					$h .= ' <span class="color-danger">'.\Asset::icon('x-circle-fill').'</span>';
				}
				$h .= '</span>';
			$h .= '</div>';
		}
		if($eCustomer['phone']) {
			$h .= '<div class="util-with-icon">';
				$h .= \Asset::icon('telephone').'<span>'.encode($eCustomer['phone']).'</span>';
			$h .= '</div>';
		}
		if($eCustomer['electronicAddress']) {
			$h .= '<div class="util-with-icon">';
				$h .= \Asset::image('main', 'facturation-electronique-logo.png', ['class' => 'asset-icon']);
				$h .= '<span>'.encode($eCustomer['electronicAddress']).'</span>';
			$h .= '</div>';
		}

		return $h;

	}

	public function getBatch(\structure\Structure $eStructure, \Collection $cCustomerGroup): string {

		$menu = '';

		if($cCustomerGroup->count() > 0) {

			$menu .= '<a data-dropdown="top-start" class="batch-group batch-item">';
				$menu .= \Asset::icon('tag');
				$menu .= '<span>'.s("Groupe").'</span>';
			$menu .= '</a>';

			$menu .= '<div class="dropdown-list">';
				$menu .= '<div class="dropdown-title">'.s("Modifier les groupes").'</div>';
				foreach($cCustomerGroup as $eCustomerGroup) {
					$menu .= '<div class="dropdown-subtitle batch-type batch-'.$eCustomerGroup['type'].'">';
						$menu .= '<span class="badge" style="'.\util\ColorUi::getBadgeStyle($eCustomerGroup['color']).'">'.encode($eCustomerGroup['name']).'</span>';
					$menu .= '</div>';
					$menu .= '<div class="dropdown-items-2 batch-type batch-'.$eCustomerGroup['type'].'">';
						$menu .= '<a data-ajax-submit="/selling/customer:doUpdateGroupAssociateCollection" data-ajax-target="#batch-customer-form" post-group="'.$eCustomerGroup['id'].'" class="dropdown-item">'.\Asset::icon('plus').' '.s(text: "Ajouter").'</a>';
						$menu .= '<a data-ajax-submit="/selling/customer:doUpdateGroupDissociateCollection" data-ajax-target="#batch-customer-form" post-group="'.$eCustomerGroup['id'].'" class="dropdown-item">'.\Asset::icon('x').' '.s("Retirer").'</a>';
					$menu .= '</div>';
				}
			$menu .= '</div>';

		}

		$menu .= '<a data-url-collection="/selling/sale:createCollection?structure='.$eStructure['id'].'" data-url="/selling/sale:create?structure='.$eStructure['id'].'&customer=" class="batch-sale batch-item">';
			$menu .= \Asset::icon('plus-circle');
			$menu .= '<span>'.s("Nouvelle vente").'</span>';
		$menu .= '</a>';

		if($eStructure->canManage()) {

			$menu .= '<a data-ajax-submit="/selling/customer:doUpdateStatusCollection" post-status="'.Customer::ACTIVE.'" data-confirm="'.s("Activer ces clients ?").'" class="batch-item">';
				$menu .= \Asset::icon('toggle-on');
				$menu .= '<span>'.s("Activer").'</span>';
			$menu .= '</a>';

			$menu .= '<a data-ajax-submit="/selling/customer:doUpdateStatusCollection" post-status="'.Customer::INACTIVE.'" data-confirm="'.s("Désactiver ces clients ?").'" class="batch-item">';
				$menu .= \Asset::icon('toggle-off');
				$menu .= '<span>'.s("Désactiver").'</span>';
			$menu .= '</a>';

		}

		return \util\BatchUi::group('batch-customer', $menu, title: s("Pour les clients sélectionnés"));

	}

	public function toggle(Customer $eCustomer) {

		$active = ($eCustomer['status'] === Customer::ACTIVE);

		// La paire de la route et non le droit d'écrire : l'activation demande la gestion, une fiche
		// absorbée n'accepte plus d'écriture, et une AMAP fermée ne fait plus revenir d'adhérent. Sans
		// destination, les `post-*` n'ont plus de lecteur : l'interrupteur inerte ne porte rien.
		$attributes = ['id' => 'customer-switch-'.$eCustomer['id']];

		if($eCustomer->assertUpdateStatus()) {
			$attributes += [
				'data-ajax' => '/selling/customer:doUpdateStatus',
				'post-id' => $eCustomer['id'],
				'post-status' => $active ? Customer::INACTIVE : Customer::ACTIVE
			];
		} else {
			$attributes['disabled'] = TRUE;
		}

		// Seul à dire l'état sur la fiche, l'interrupteur le dit en mots, comme celui d'une boutique (`ShopUi`)
		return \util\TextUi::switch($attributes, $active, s("Activé"), s("Désactivé"));

	}

	public function displayTitle(Customer $eCustomer): string {

		$title = encode($eCustomer->getName());

		if($eCustomer['color']) {
			$title .= ' '.CustomerUi::getCircle($eCustomer);
		}

		$state = '';

		if($eCustomer['mergedTo']->notEmpty()) {
			$state = '<span class="badge badge-neutral">'.s("Fusionnée").'</span>';
		}

		// Pas de roue : chaque geste de la fiche est posé dans ses disques ou dans une rangée (`getActions()`), et le
		// numéro ouvre la liste de ses propriétés (`getRecordItems()`).
		return \main\DesignUi::getPageHeader(
			$title,
			state: $state,
			tools: $this->toggle($eCustomer),
			back: \structure\StructureUi::urlSellingCustomers($eCustomer['structure'])
		);

	}

	/**
	 * La fiche d'un client, sur le modèle de la fiche facture (`InvoiceUi::view()`) : ses propriétés en rangées et ses ventes
	 * par année au pied, à gauche, ses gestes en disques dans la colonne de côté. Sous 992 px les deux colonnes se fondent,
	 * la fiche puis ses gestes, chacun à son rang par `order`. Sans aucun geste, la fiche prend toute la largeur.
	 */
	public function getOne(Customer $eCustomer, \Collection $cSaleTurnover, bool $tint = FALSE): string {

		$eCustomer->expects(['invite', 'contact']);

		// Les ventes du client par année, au pied de la fiche comme celles d'un produit (`ProductUi::getAnalyze()`)
		if(
			$eCustomer['structure']->canAnalyzeCommercialisation() and
			$cSaleTurnover->notEmpty()
		) {
			$foot = AnalyzeUi::getRecordFoot($cSaleTurnover, fn(int $year) => '/selling/customer:analyze?id='.$eCustomer['id'].'&year='.$year, share: FALSE);
		} else {
			$foot = '';
		}

		// `customer-presentation` : l'enregistrement de la fiche la surligne (`doUpdate`, page/customer.p.php)
		$record = \main\DesignUi::getRecord('<ul class="util-record-list">'.$this->getRecordItems($eCustomer, $tint).'</ul>'.$foot, fit: 'wide-narrow', attributes: ['id' => 'customer-presentation']);

		$actions = $this->getActions($eCustomer);

		if($actions === '') {
			return '<div class="mb-2">'.$record.'</div>';
		}

		return \main\DesignUi::getLayoutAside($record, $actions, 'md', attributes: ['class' => 'mb-2']);

	}

	/**
	 * Les rangées de la fiche. Un point de vente n'a ni compte, ni adresse, ni coordonnées : il dit sa clientèle.
	 */
	protected function getRecordItems(Customer $eCustomer, bool $tint): string {

		$h = \main\DesignUi::getRecordItem(s("Numéro"), $this->getRecordNumber($eCustomer, $tint));
		$h .= \main\DesignUi::getRecordItem(s("Catégorie"), self::getCategory($eCustomer));

		if($eCustomer['destination'] === Customer::COLLECTIVE) {
			return $h.\main\DesignUi::getRecordItem(s("Clientèle"), s("Particuliers"));
		}

		$h .= $this->getRecordAccount($eCustomer);

		if($eCustomer['type'] === Customer::PRO) {

			$address = $eCustomer->hasAddress() ?
				'<address class="mb-0">'.encode($eCustomer->getLegalName()).'<br/>'.$eCustomer->getBestInvoiceAddress('html').'</address>' :
				\user\Country::ask($eCustomer['invoiceCountry'])['name'];

			$h .= \main\DesignUi::getRecordItem(s("Adresse de facturation"), $address);

		} else if($eCustomer->hasInvoiceAddress()) {
			$h .= \main\DesignUi::getRecordItem(s("Adresse de facturation"), '<address class="mb-0">'.$eCustomer->getInvoiceAddress('html').'</address>');
		}

		// Une adresse de livraison identique à celle de facturation n'est écrite qu'une fois, et celle d'un
		// professionnel qui n'a qu'elle tient lieu d'adresse de facturation (`getBestInvoiceAddress()`).
		if($eCustomer->hasInvoiceAddress()) {
			$delivery = $eCustomer->hasDistinctDeliveryAddress();
		} else {
			$delivery = ($eCustomer->hasDeliveryAddress() and $eCustomer['type'] !== Customer::PRO);
		}

		if($delivery) {
			$h .= \main\DesignUi::getRecordItem(s("Adresse de livraison"), '<address class="mb-0">'.$eCustomer->getDeliveryAddress('html').'</address>');
		}

		$contact = $this->getContact($eCustomer, $eCustomer['contact']);

		if($contact !== '') {
			$h .= \main\DesignUi::getRecordItem(s("Coordonnées"), '<div>'.$contact.'</div>');
		}

		if($eCustomer['siret']) {
			$h .= \main\DesignUi::getRecordItem(s("SIRET"), encode($eCustomer['siret']));
		}

		if($eCustomer['vatNumber']) {

			$vat = encode($eCustomer['vatNumber']);

			if($eCustomer['vatApplication'] !== Customer::NORMAL) {
				$vat .= '<div class="util-annotation">'.self::p('vatApplication')->values[$eCustomer['vatApplication']].'</div>';
			}

			$h .= \main\DesignUi::getRecordItem(s("TVA"), $vat);

		}

		$discount = ($eCustomer['discount'] > 0) ?
			\util\TextUi::pc($eCustomer['discount']) :
			'<span class="util-empty">'.s("Aucune").'</span>';

		$h .= \main\DesignUi::getRecordItem(s("Remise commerciale"), $eCustomer->quick('discount', $discount));

		if($eCustomer['groups']) {
			$h .= \main\DesignUi::getRecordItem(p("Groupe", "Groupes", count($eCustomer['groups'])), $this->getGroups($eCustomer));
		}

		return $h;

	}

	/**
	 * Le numéro de la fiche, à la forme et à la teinte de celui de la liste (`getListNumber()`), sans lien : la fiche
	 * où il mènerait est celle qu'on lit.
	 */
	protected function getRecordNumber(Customer $eCustomer, bool $tint): string {
		return '<span class="btn btn-sm btn-outline-number btn-readonly'.($tint ? ' customer-list-number-'.$eCustomer['type'] : '').'">'.encode($eCustomer['number']).'</span>';
	}

	/**
	 * La rangée du compte client : le compte ouvert, l'invitation en cours ou expirée avec son annulation, ou rien,
	 * avec l'invitation à en créer un. L'adresse du compte ou de l'invitation n'est écrite que si elle n'est pas celle
	 * de la rangée Coordonnées.
	 */
	protected function getRecordAccount(Customer $eCustomer): string {

		$eInvite = $eCustomer['invite'];

		if($eCustomer['user']->notEmpty()) {
			$account = ($eCustomer['user']['email'] === $eCustomer['email']) ?
				s("Ouvert") :
				'<span class="text-break">'.encode($eCustomer['user']['email']).'</span>';
		} else {
			$account = '';
		}

		// Une invitation en cours reste sur la fiche même quand le client a déjà un compte, ce qu'une fusion peut produire :
		// sans quoi elle ne pourrait plus être annulée
		if(
			$eInvite->isValid() and
			$eInvite->canWrite()
		) {

			$date = \util\DateUi::numeric($eInvite['expiresAt']);
			$isSameEmail = ($eInvite['email'] === $eCustomer['email']);

			$cancel = '<a data-ajax="/structure/invite:doDelete" post-id="'.$eInvite['id'].'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('envelope-x').' '.s("Annuler l'invitation").'</a>';

			if($eInvite->acceptExpired()) {

				$state = '<span class="badge badge-outline badge-info">'.s("Invitation envoyée").'</span>';
				$annotation = $isSameEmail ?
					s("valable jusqu'au {date}", ['date' => $date]) :
					s("à {email}, valable jusqu'au {date}", ['email' => encode($eInvite['email']), 'date' => $date]);

				// Le lien que le client a reçu par e-mail, à lui redonner s'il ne le retrouve pas, tant qu'il n'a pas de
				// compte : le lien sert à en créer un
				if($eCustomer['user']->empty()) {
					$action = '<div class="hide" id="customer-invite-url">'.$eInvite->getLink().'</div>';
					$action .= \util\TextUi::copy('#customer-invite-url', s("Lien copié"), s("Copier le lien"), 'btn btn-sm btn-outline-primary');
					$action .= ' '.$cancel;
				} else {
					$action = $cancel;
				}

			} else {

				$state = '<span class="badge badge-outline badge-neutral">'.s("Invitation expirée").'</span>';
				$annotation = $isSameEmail ?
					s("expirée le {date}", ['date' => $date]) :
					s("à {email}, expirée le {date}", ['email' => encode($eInvite['email']), 'date' => $date]);

				$action = $cancel;

			}

			// Un seul bloc pour la marque et sa précision : la fiche à branches met en ligne les enfants directs de la valeur
			return \main\DesignUi::getRecordItem(
				s("Compte client"),
				'<div>'.($account === '' ? '' : '<div>'.$account.'</div>').$state.'<div class="util-annotation">'.$annotation.'</div></div>',
				$action,
				'util-record-item-action-below'
			);

		}

		if($account !== '') {
			return \main\DesignUi::getRecordItem(s("Compte client"), $account);
		}

		$none = '<span class="util-empty">'.s("Aucun").'</span>';

		if(
			$eCustomer->assertWrite() and
			$eCustomer->canManage() and
			$eCustomer->acceptInvite() and
			$eInvite->empty()
		) {

			return \main\DesignUi::getRecordItem(
				s("Compte client"),
				$none,
				'<a href="/selling/customerInvite:create?customer='.$eCustomer['id'].'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('envelope').' '.s("Inviter à créer un compte client").'</a>',
				'util-record-item-action-below'
			);

		}

		return \main\DesignUi::getRecordItem(s("Compte client"), $none);

	}

	/**
	 * Les gestes de la fiche, à même la colonne de côté, en disques légendés : la vente, la facturation, la
	 * modification, la cagnotte, puis « Plus d'actions », qui ouvre la liste des gestes rares (`getMoreActions()`).
	 * L'état se change par l'interrupteur de la tête (`toggle()`), l'invitation depuis la rangée Compte client.
	 */
	public function getActions(Customer $eCustomer): string {

		// ⚠️ assertWrite() et non canWrite() : « Saisir une vente » se refuse sur une structure école
		// (`Sale::acceptCreate()`), et une fiche absorbée n'accepte plus d'écriture.
		if($eCustomer->assertWrite() === FALSE) {
			return '';
		}

		$h = \main\DesignUi::getDiscLink(s("Saisir une vente"), 'plus-circle', ['href' => '/selling/sale:create?structure='.$eCustomer['structure']['id'].'&customer='.$eCustomer['id']]);
		$h .= \main\DesignUi::getDiscLink(s("Facturer les ventes"), 'file-earmark-text', ['href' => '/selling/invoice:createCollection?customer='.$eCustomer['id']]);
		$h .= \main\DesignUi::getDiscLink(s("Modifier le client"), 'pencil', ['href' => '/selling/customer:update?id='.$eCustomer['id']]);

		if($eCustomer->canManage()) {

			if($eCustomer->acceptEnableWallet()) {
				$h .= \main\DesignUi::getDiscLink(s("Activer la cagnotte"), 'piggy-bank', ['href' => '/payment/wallet:enable?structure='.$eCustomer['structure']['id'].'&customer='.$eCustomer['id']]);
			}

			if($eCustomer->acceptDisableWallet() and $eCustomer->acceptDisableWalletPass()) {
				$h .= \main\DesignUi::getDiscLink(s("Désactiver la cagnotte"), 'piggy-bank', ['data-ajax' => '/payment/wallet:doDisable', 'post-id' => $eCustomer['id']]);
			}

		}

		$h .= $this->getMoreActions($eCustomer);

		return '<div class="util-record-actions util-discs">'.$h.'</div>';

	}

	/**
	 * « Plus d'actions » : l'achat, puis après un trait la fusion et le détachement du compte, puis après un trait la
	 * suppression.
	 */
	protected function getMoreActions(Customer $eCustomer): string {
		return \main\DesignUi::getDiscMore($this->getPurchaseItem($eCustomer), $this->getDangerItems($eCustomer, deleteApart: TRUE));
	}

	public function getTabs(Customer $eCustomer, \Collection $cGrid, \Collection $cGridGroup, \Collection $cSale, \Collection $cPurchase, \Collection $cEmail, \Collection $cInvoice, \Collection $cWallet, int $walletPage, \Collection $cPaymentMethod): string {

		$h = '<div class="tabs tabs-h tabs-h-fold" id="customer-tabs-wrapper" onrender="'.encode('Lime.Tab.restore(this, "sales", "'.GET('tab', ['sales', 'purchases', 'invoices', 'wallet'], '').'")').'">';

			$h .= '<div class="tabs-item">';
				$h .= \main\DesignUi::getTabItem('sales', s("Ventes").' '.\main\DesignUi::getCounter($cSale->count(), 'solid'), TRUE);
				if($cPurchase->notEmpty()) {
					$h .= \main\DesignUi::getTabItem('purchases', s("Achats").' '.\main\DesignUi::getCounter($cPurchase->count(), 'solid'));
				}
				if($eCustomer->hasWalletHistory()) {
					$wallet = ($eCustomer['wallet'] !== NULL) ?
						\util\TextUi::money($eCustomer['wallet']) :
						\Asset::icon('x-circle-fill');
					$h .= \main\DesignUi::getTabItem('wallet', s("Cagnotte").' <span class="badge badge-outline">'.$wallet.'</span>');
				}
				$grid = s("Prix personnalisés");
				if($cGrid->notEmpty()) {
					$grid .= ' '.\main\DesignUi::getCounter($cGrid->count(), 'solid');
				}
				if($cGridGroup->count() > 0) {
					$grid .= '  +'.\main\DesignUi::getCounter($cGridGroup->count(), 'solid');
				}
				$h .= \main\DesignUi::getTabItem('grid', $grid);
				if($cInvoice->notEmpty()) {
					$h .= \main\DesignUi::getTabItem('invoices', s("Factures").' '.\main\DesignUi::getCounter($cInvoice->count(), 'solid'));
				}
				if($eCustomer['contact']->notEmpty()) {
					$h .= \main\DesignUi::getTabItem('emails', s("E-mails"));
				}
			$h .= '</div>';

			$h .= '<div>';
				$h .= '<div data-tab="sales" class="tab-panel selected">';

					$h .= new \selling\SaleUi()->getListSales($eCustomer['structure'], $cSale, hide: ['customer'], show: ['average', 'readerCheckout'], cPaymentMethod: $cPaymentMethod, origin: 'customer');

					if($cSale->empty()) {

						// Une fiche absorbée est vide parce que la fusion vient de l'emporter ailleurs :
						// l'inviter à se remplir serait recréer ce qu'on a réuni.
						$create = $eCustomer->assertWrite() ?
							'<a href="/selling/sale:create?structure='.$eCustomer['structure']['id'].'&customer='.$eCustomer['id'].'" class="btn btn-primary">'.s("Saisir une première vente").'</a>' :
							'';

						$h .= \main\DesignUi::getBlockEmpty(s("Aucune vente pour ce client"), buttons: $create);

					}

				$h .= '</div>';

				if($cPurchase->notEmpty()) {
					$h .= '<div data-tab="purchases" class="tab-panel">';
						$h .= new \selling\SaleUi()->getListPurchases($eCustomer['structure'], $cPurchase);
					$h .= '</div>';
				}

				if($eCustomer->hasWalletHistory()) {
					$h .= '<div data-tab="wallet" class="tab-panel">';
						$h .= new \payment\WalletUi()->getHistory($eCustomer, $cWallet, $walletPage);
					$h .= '</div>';
				}

				$h .= '<div data-tab="grid" class="tab-panel">';
					$h .= new \selling\GridUi()->getGridByCustomer($eCustomer, $cGrid, $cGridGroup);
				$h .= '</div>';

				if($cInvoice->notEmpty()) {
					$h .= '<div data-tab="invoices" class="tab-panel">';
						$h .= new \selling\InvoiceUi()->getList($cInvoice, $cPaymentMethod, hide: ['customer'], origin: 'customer');
					$h .= '</div>';
				}

				if($eCustomer['contact']->notEmpty()) {
					$h .= '<div data-tab="emails" class="tab-panel">';

						$h .= new \mail\ContactUi()->getOpt($eCustomer['contact']);

						if($cEmail->notEmpty()) {

							$h .= '<h3>'.s("Derniers e-mails").'</h3>';
							$h .= new \mail\EmailUi()->getList($cEmail);

						}
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getUpdate(Customer $eCustomer, string $class = ''): string {

		// ⚠️ assertWrite() et non canWrite() : le menu propose « Saisir une vente », que
		// `Sale::acceptCreate()` refuse sur une ferme école. `assert*` pose les deux questions,
		// le droit du lecteur et l'état de l'élément (`framework/core/Data.php:1983`) — un `can*`
		// seul offrait un geste que l'action allait refuser.
		if($eCustomer->assertWrite() === FALSE) {
			return '';
		}

		$eCustomer->expects(['invite']);

		$items = '<a href="/selling/sale:create?structure='.$eCustomer['structure']['id'].'&customer='.$eCustomer['id'].'" class="dropdown-item">'.s("Saisir une vente").'</a>';
		$items .= '<a href="/selling/invoice:createCollection?customer='.$eCustomer['id'].'" class="dropdown-item">'.s("Facturer les ventes").'</a>';

		$items .= $this->getPurchaseItem($eCustomer);

		$items .= '<div class="dropdown-divider"></div>';

		$items .= '<a href="/selling/customer:update?id='.$eCustomer['id'].'" class="dropdown-item">'.s("Modifier le client").'</a>';

		if($eCustomer->canManage()) {

			if($eCustomer->acceptEnableWallet() or $eCustomer->acceptDisableWallet()) {
				if($eCustomer->acceptEnableWallet()) {
					$items .= '<a href="/payment/wallet:enable?structure='.$eCustomer['structure']['id'].'&customer='.$eCustomer['id'].'" class="dropdown-item">'.s("Activer la cagnotte").'</a>';
				}
				if($eCustomer->acceptDisableWallet() and $eCustomer->acceptDisableWalletPass()) {
					$items .= '<a data-ajax="/payment/wallet:doDisable" post-id="'.$eCustomer['id'].'" class="dropdown-item">'.s("Désactiver la cagnotte").'</a>';
				}
			}

			if(
				$eCustomer->acceptInvite() and
				$eCustomer['invite']->empty()
			) {
				$items .= '<a href="/selling/customerInvite:create?customer='.$eCustomer['id'].'" class="dropdown-item">'.s("Inviter à créer un compte client").'</a>';
			}

		}

		$danger = $this->getDangerItems($eCustomer);

		// Le titre et son trait ne se posent qu'une fois qu'il reste un geste, sinon la rubrique s'annonce vide.
		if($danger !== '') {
			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
			$items .= $danger;
		}

		return \main\DesignUi::getGear($items, encode($eCustomer->getName()), $class);

	}

	/**
	 * « Saisir un achat », entrée de menu commune à la roue de la liste et à « Plus d'actions » de la fiche.
	 */
	protected function getPurchaseItem(Customer $eCustomer): string {

		if($eCustomer->acceptPurchase() === FALSE) {
			return '';
		}

		return '<a href="/selling/sale:create?structure='.$eCustomer['structure']['id'].'&customer='.$eCustomer['id'].'&purchase=1" class="dropdown-item">'.s("Saisir un achat").'</a>';

	}

	/**
	 * Les entrées de menu qui défont une fiche, communes à la roue de la liste et à « Plus d'actions » de la fiche :
	 * la fusion, le détachement du compte client et la suppression. Les trois se refusent chacune pour leur compte.
	 *
	 * @param bool $deleteApart Pose un trait au-dessus de la suppression quand une autre entrée la précède.
	 */
	protected function getDangerItems(Customer $eCustomer, bool $deleteApart = FALSE): string {

		if(
			$eCustomer->canManage() === FALSE and
			$eCustomer->canDelete() === FALSE
		) {
			return '';
		}

		$items = '';

		// C'est cette fiche-ci qui sera absorbée : le geste ne s'offre que si elle peut l'être,
		// plutôt que de laisser l'écran de fusion refuser au bout du parcours.
		if($eCustomer->acceptMerged()) {
			$items .= '<a href="/selling/customer:merge?id='.$eCustomer['id'].'" class="dropdown-item">'.s("Fusionner avec un autre client").'</a>';
		}

		if($eCustomer['user']->notEmpty()) {
			$items .= '<a data-ajax="/selling/customer:doDissociateUser" post-id="'.$eCustomer['id'].'" class="dropdown-item" data-confirm="'.s("Ce client n'aura plus de compte client et ne pourra plus se connecter à l'espace client de votre structure. Confirmer ?").'">'.s("Détacher le compte client").'</a>';
		}

		if($eCustomer->assertDelete()) {

			if($deleteApart and $items !== '') {
				$items .= '<div class="dropdown-divider"></div>';
			}

			$items .= '<a data-ajax="/selling/customer:doDelete" post-id="'.$eCustomer['id'].'" class="dropdown-item" data-confirm="'.s("Confirmer la suppression du client ?").'">'.s("Supprimer le client").'</a>';
		}

		return $items;

	}

	public function getHome(\Collection $cCustomerPrivate, \Collection $cCustomerPro, \Collection $cShop, \Collection $cSale, \Collection $cInvoice, array $sellerTypesSale, array $sellerTypesInvoice): string {

		$h = '';

		if($cCustomerPro->notEmpty()) {

			$h .= '<h2>';
				$h .= s("Mes producteurs");
				$h .= ' <small class="color-muted">'.s("en tant que professionnel").'</small>';
			$h .= '</h2>';

			$h .= new \selling\OrderUi()->getPro($cCustomerPro);

		}

		if($cCustomerPrivate->notEmpty()) {

			$h .= new \payment\WalletUi()->getPublic($cCustomerPrivate);

		}

		if($cShop->notEmpty()) {
			$h .= '<h2>'.s("Les boutiques de mes producteurs").'</h2>';
			$h .= new \shop\ShopUi()->getWidgetCollection($cShop);

		}

		if($cSale->notEmpty()) {

			$h .= '<h2>';
				$h .= s("Mes dernières commandes");
				if($cCustomerPro->notEmpty()) {
					$h .= ' <small class="color-muted">'.s("en tant que particulier").'</small>';
				}
			$h .= '</h2>';

			$h .= new \selling\OrderUi()->getSales($cSale, Customer::PRIVATE, $sellerTypesSale);

			if($cSale->count() === 5) {

				$h .= '<div>';
					$h .= '<a href="/commandes/particuliers" class="btn btn-secondary">'.\Asset::icon('search').' '.s("Toutes mes commandes").'</a>';
				$h .= '</div>';

			}

			$h .= '<br/>';

		}

		if($cInvoice->notEmpty()) {

			$h .= '<h2>';
				$h .= s("Mes dernières factures");
				if($cCustomerPro->notEmpty()) {
					$h .= ' <small class="color-muted">'.s("en tant que particulier").'</small>';
				}
			$h .= '</h2>';

			$h .= new \selling\OrderUi()->getInvoices($cInvoice, Customer::PRIVATE, $sellerTypesInvoice);

			if($cInvoice->count() === 5) {

				$h .= '<div>';
					$h .= '<a href="/factures/particuliers" class="btn btn-secondary">'.\Asset::icon('search').' '.s("Toutes mes factures").'</a>';
				$h .= '</div>';

			}

			$h .= '<br/>';

		}

		return $h;

	}

	/**
	 * Depuis la recherche d'un champ (`$origin` vaut `field`, caisse et abonnement), le client est un particulier, seul
	 * client que ces champs acceptent : la catégorie ne se choisit pas, et la page la pose sans la lire du formulaire.
	 */
	public function create(Customer $eCustomer, \external\Document $eDocument = new \external\Document(), ?string $origin = NULL): \Panel {

		$eCustomer->expects(['nGroup', 'structure', 'user']);

		$form = new \util\FormUi(['columns' => 1]);

		$eCustomer['type'] ??= NULL;
		$eCustomer['destination'] ??= NULL;
		$eCustomer['deliveryCountry'] = $eCustomer['structure']['legalCountry'];
		$eCustomer['invoiceCountry'] = $eCustomer['structure']['legalCountry'];
		$eCustomer['cGroup?'] = fn() => new \Collection();

		$eStructure = $eCustomer['structure'];

		$h = '';
		$h .= $form->openAjax('/selling/customer:doCreate', ['class' => 'customer-form-'.($eCustomer['type'] ?: 'unknown'), 'onrender' => 'Customer.renderCategory(this)']);

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('structure', $eStructure['id']);

			if($eDocument->notEmpty()) {
				$h .= $form->hidden('origin', 'external');
				$h .= $form->hidden('document', $eDocument);
			}

			if($origin === 'field') {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $this->write('create', $form, $eCustomer, ($origin !== 'field'), $eDocument->notEmpty() ? $eCustomer['sirenPrinted'] : NULL);

			$h .= $form->group(
				content: $form->submit(s("Créer le client"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-customer-create',
			title: s("Ajouter un client"),
			body: $h,
			width: \Panel::RECORD
		);

	}

	public function createCollective(Customer $eCustomer): \Panel {

		$eCustomer->expects(['structure']);

		$form = new \util\FormUi(['columns' => 1]);

		$eCustomer['type'] = Customer::INDIVIDUAL;
		$eCustomer['destination'] = Customer::COLLECTIVE;
		$eCustomer['deliveryCountry'] = $eCustomer['structure']['legalCountry'];
		$eCustomer['invoiceCountry'] = $eCustomer['structure']['legalCountry'];

		$eStructure = $eCustomer['structure'];

		$h = '';

		$h .= $form->openAjax('/selling/customer:doCreate', ['class' => 'customer-form-'.Customer::COLLECTIVE]);

			if($eCustomer['firstMarket'] ?? FALSE) {
				$h .= \main\DesignUi::getCallout('info', s("Créez un premier point de vente pour utiliser la caisse enregistreuse virtuelle de {siteName}.<br/>Un point de vente peut être un marché, une AMAP ou tout autre lieu dans lequel vous vendez régulièrement vos produits à une clientèle variée."));
			}

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('origin', 'market');
			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('category', Customer::COLLECTIVE);

			$h .= $this->write('create', $form, $eCustomer, FALSE);

			$h .= $form->group(
				content: $form->submit(s("Créer le point de vente"), ['class' => 'btn btn-primary btn-lg'])
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-customer-create',
			title: s("Ajouter un point de vente"),
			body: $h,
			width: \Panel::RECORD
		);

	}

	public function update(Customer $eCustomer): \Panel {

		$eCustomer->expects(['nGroup', 'electronicAddressDirectory']);

		$form = new \util\FormUi(['columns' => 1]);

		$h = '';

		$formClass = ($eCustomer['destination'] === Customer::COLLECTIVE) ? 'customer-form-'.Customer::COLLECTIVE : 'customer-form-'.$eCustomer['type'];

		$h .= $form->openAjax('/selling/customer:doUpdate', ['class' => $formClass, 'onrender' => 'Customer.renderCategory(this)']);

			$h .= $form->hidden('id', $eCustomer['id']);

			$h .= $this->write('update', $form, $eCustomer, ($eCustomer['destination'] !== Customer::COLLECTIVE));

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-customer-update',
			title: s("Modifier un client"),
			body: $h,
			close: 'passthrough',
			width: \Panel::RECORD
		);

	}

	public function updateSelfConsumption(\util\FormUi $form, Customer $eCustomer): string {

		if($eCustomer->assertSelfConsumption() === FALSE) {
			return '';
		}

		$h = $this->getSelfConsumptionProductAlert($eCustomer);
		$h .= $form->dynamicGroups($eCustomer, ['accountingNature', 'accountingAccountNumber']);

		return $h;

	}

	public function updateForElectronicAddress(Customer $eCustomer): \Panel {

		$title = s("Paramétrer la facturation électronique");
		$close = 'passthrough';

		$form = new \util\FormUi();

		$h = \main\DesignUi::getCallout('info', s("Certaines informations sont nécessaires pour établir une facture électronique pour ce client.<br/>Vérifiez-les et complétez-les ci-dessous."));

		$h .= $form->openAjax('/selling/customer:doUpdateForElectronicAddress');

			$h .= $form->hidden('id', $eCustomer['id']);

			$h .= $form->group(
				s("Client"),
				'<b>'.encode($eCustomer->getName()).'</b>'
			);

			$h .= $form->dynamicGroups($eCustomer, ['siret', 'invoiceCountry'], ['siret' => function(\PropertyDescriber $d) {
				\main\PlaceUi::querySiret($d, 'invoice');
			}]);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-customer-update-for-electronic-address',
			title: $title,
			body: $h,
			close: $close
		);

	}

	/**
	 * Le groupe se rend seul quand la catégorie change, `customer:getGroupField` remplaçant le champ entier par son
	 * identifiant : la liste des groupes proposés dépend de la catégorie.
	 */
	public function getGroupField(\util\FormUi $form, Customer $eCustomer): string {
		return $form->dynamicGroup($eCustomer, 'groups', self::getGroupCallback());
	}

	/**
	 * Le champ porte le type pour lequel il a été rendu, que l'enregistrement compare au type posté (étape
	 * `groups.rendered`, `Customer::properties()`) : il voyage dans le groupe, que la réponse remplace en entier.
	 */
	protected static function getGroupCallback(): \Closure {
		return function(\PropertyDescriber $d) {
			$d->group = ['id' => 'customer-group-field'] + self::getCategoryAttributes(Customer::PRIVATE, Customer::PRO);
			$d->after = fn(\util\FormUi $form, Customer $e) => $form->hidden('groupsType', $e['type']);
		};
	}

	/**
	 * Les attributs d'une carte, d'une rangée ou d'un champ que seules ces catégories montrent : un seul formulaire sert
	 * les trois catégories, et le choix de la catégorie bascule ce qu'il montre sans le recharger (customer.css,
	 * `Customer.changeCategory()`).
	 */
	protected static function getCategoryAttributes(string ...$categories): array {
		return ['class' => 'customer-form-category'.implode('', array_map(fn(string $category) => ' customer-form-'.$category, $categories))];
	}

	/**
	 * Les cartes du formulaire, pour un client particulier ou professionnel, ou pour un point de vente.
	 *
	 * Un champ partagé par deux catégories n'est rendu qu'une fois, sinon il serait posté deux fois : la carte
	 * Entreprise du professionnel et Coordonnées du particulier sont une seule carte, dont le titre suit la catégorie.
	 *
	 * Une carte qui ne porte qu'un champ garde son libellé sur la ligne de ce champ quand la largeur le permet, par la
	 * bascule `form-columns-xs`.
	 */
	protected function write(string $action, \util\FormUi $form, Customer $eCustomer, bool $withCategory, ?string $sirenPrinted = NULL): string {

		$eStructure = $eCustomer['structure'];
		$hasVat = $eStructure->hasVat();

		$inline = 'form-columns form-columns-25 form-columns-xs';
		$attributes = fn(string ...$categories) => self::getCategoryAttributes(...$categories);
		$attributesInline = fn(string ...$categories) => ['class' => self::getCategoryAttributes(...$categories)['class'].' '.$inline];

		$head = [];

		if($withCategory) {
			$head[] = ($action === 'create') ? 'category*' : 'category';
		}

		if(
			($action === 'update' or $withCategory) and
			$eCustomer['nGroup'] > 0 and
			$eCustomer['destination'] !== Customer::COLLECTIVE
		) {
			$head[] = 'groups';
		}

		$address = fn(string $prefix, string $before = '') => $form->group(
			NULL,
			$before.'<div class="form-control-address">'.$form->address($prefix, $eCustomer).'</div>',
			['data-wrapper' => $prefix.'Address']
		);

		// Les deux pays sont dans la liste que construit un point de vente (CustomerLib::getPropertiesDefault()), qui les
		// exige : ils voyagent cachés, un point de vente n'ayant pas d'adresse à saisir
		$countries = fn(\user\Country $eCountryDelivery, \user\Country $eCountryInvoice) => \util\FormUi::html($form->hidden('deliveryCountry', $eCountryDelivery).$form->hidden('invoiceCountry', $eCountryInvoice));

		$sections = [];

		// Un point de vente enregistré ne change pas de catégorie : son formulaire ne porte que ses champs
		if($eCustomer['destination'] === Customer::COLLECTIVE) {

			$sections[] = ['title' => s("Point de vente"), 'fields' => ['name*', $countries($eCustomer['deliveryCountry'], $eCustomer['invoiceCountry'])], 'attributes' => ['class' => $inline]];

			if($action === 'update') {
				$sections[] = ['title' => s("Paramétrage"), 'fields' => ['color'], 'attributes' => ['class' => $inline]];
			}

		} else {

			$identity = [];

			if($action === 'update' and $eCustomer['user']->notEmpty()) {
				$identity[] = \util\FormUi::html('<div class="mb-1">'.\util\FormUi::info(\Asset::icon('person-circle').' '.s("Ce client a un compte, il peut changer lui-même ces informations.")).'</div>');
			}

			// Le SIRET vient en tête : c'est lui qui identifie un client professionnel, sur la facture comme à l'annuaire
			// de la facturation électronique
			$identity[] = \util\FormUi::row(['siret', 'vatNumber'], after: \main\PlaceUi::getSiretResults('delivery'), attributes: $attributes(Customer::PRO), columns: 2);
			$identity[] = \util\FormUi::row(['commercialName*', 'legalName'], attributes: $attributes(Customer::PRO), columns: 2);
			$identity[] = \util\FormUi::row(['firstName', 'lastName*'], attributes: $attributes(Customer::PRIVATE), columns: 2);
			$identity[] = \util\FormUi::row(['email', 'phone'], columns: 2);
			$identity[] = 'contactName';

			if($eStructure->acceptInvoicing()) {
				$identity[] = 'electronicAddress';
			}

			$sections[] = [
				'title' => '<span class="'.$attributes(Customer::PRO)['class'].'">'.s("Entreprise").'</span><span class="'.$attributes(Customer::PRIVATE)['class'].'">'.s("Coordonnées").'</span>',
				'fields' => $identity,
				'attributes' => $attributes(Customer::PRIVATE, Customer::PRO)
			];

			// Le pays de facturation est exigé du particulier (CustomerLib::getPropertiesDefault()), qui n'a pas d'adresse de
			// facturation à sa création : il voyage caché et suit le pays de livraison (Customer.changeDeliveryCountry())
			$beforeDelivery = ($action === 'create') ?
				'<div class="'.$attributes(Customer::PRIVATE)['class'].'">'.$form->hidden('invoiceCountry', $eCustomer['invoiceCountry'], ['data-delivery-country' => '']).'</div>' :
				'';

			$sections[] = ['title' => s("Adresse de livraison"), 'fields' => [\util\FormUi::html($address('delivery', $beforeDelivery))], 'attributes' => $attributes(Customer::PRIVATE, Customer::PRO)];

			$before = $form->checkbox(NULL, '1', [
				'onclick' => 'Customer.changeAddress(this);',
				'checked' => ($eCustomer['invoiceStreet1'] === NULL and $eCustomer['invoiceCity'] === NULL),
				'callbackLabel' => fn($input) => $input.' '.s("Même adresse que la livraison")
			]);

			$billing = [\util\FormUi::html('<div class="customer-form-address">'.$address('invoice', $before).'</div>')];

			if($hasVat) {
				$billing[] = 'vatApplication';
			} else {
				$billing[] = \util\FormUi::html($form->hidden('vatApplication', Customer::NORMAL));
			}

			// Un particulier n'a une adresse de facturation qu'une fois créé
			$sections[] = [
				'title' => s("Facturation"),
				'fields' => $billing,
				'attributes' => ($action === 'update') ? $attributes(Customer::PRIVATE, Customer::PRO) : $attributes(Customer::PRO)
			];

			if($action === 'create') {

				if($withCategory) {
					// Les adresses du client, réservées au particulier et au professionnel, ne sont pas postées pour un point de vente
					$sections[] = ['title' => s("Point de vente"), 'fields' => ['name*', $countries($eStructure['legalCountry'], $eStructure['legalCountry'])], 'attributes' => $attributesInline(Customer::COLLECTIVE)];
				}

				if($eStructure->conf(\structure\Feature::class)['hasWallet']) {
					$sections[] = ['title' => s("Paramétrage"), 'fields' => ['walletEnabled'], 'attributes' => $attributesInline(Customer::PRIVATE)];
				}

			} else {

				$sections[] = [
					'title' => s("Paramétrage"),
					'fields' => [
						\util\FormUi::row(
							['defaultPaymentMethod', 'discount'],
							after: \util\FormUi::info(s("Ces choix ne modifient pas les ventes déjà créées.")),
							attributes: $attributes(Customer::PRIVATE, Customer::PRO),
							columns: 2
						),
						'color',
						\util\FormUi::rubric(s("Adresses e-mail des documents"), [
							\util\FormUi::html(\util\FormUi::info(s("Plusieurs adresses possibles, séparées par des virgules. Sans adresse, le document part à l'adresse e-mail du client."))),
							'orderFormEmail',
							'deliveryNoteEmail',
							'invoiceEmail',
						], attributes: $attributesInline(Customer::PRO)),
					],
					'attributes' => $attributes(Customer::PRIVATE, Customer::PRO)
				];

			}

		}

		if($action === 'update') {

			$accounting = [];

			if($eCustomer->acceptAccountingRestore()) {
				$accounting[] = 'accountingIgnored';
			}

			$selfConsumption = $this->updateSelfConsumption($form, $eCustomer);

			if($selfConsumption !== '') {
				$accounting[] = \util\FormUi::html($selfConsumption);
			}

			// Libellés au-dessus même pour un champ seul : celui d'accountingIgnored ne tient pas sur une ligne au quart
			if($accounting !== []) {
				$sections[] = ['title' => s("Comptabilité"), 'fields' => $accounting];
			}

		}

		$callbacks = [
			'category' => fn(\PropertyDescriber $d) => $this->describeCategory($d, $action, $hasVat),
			'category*' => fn(\PropertyDescriber $d) => $this->describeCategory($d, $action, $hasVat),
			'groups' => self::getGroupCallback(),
			'siret' => function(\PropertyDescriber $d) use($sirenPrinted) {
				$d->label = s("SIRET");
				// La recherche se rend sous toute la rangée SIRET et TVA, que le row() du formulaire lui pose
				\main\PlaceUi::querySiret($d, 'delivery', row: TRUE);
				if($sirenPrinted !== NULL) {
					$d->after = \util\FormUi::info(s("La facture porte le SIREN {value}. Le SIRET commence par ces 9 chiffres et en compte 14.", $sirenPrinted)).$d->after;
				}
			},
			'vatNumber' => function(\PropertyDescriber $d) {
				$d->label = s("Numéro de TVA");
				\main\PlaceUi::proposeVatNumber($d);
			},
			'legalName' => function(\PropertyDescriber $d) {
				$d->attributes = ['placeholder' => s("Si elle diffère du nom commercial")];
				$d->after = '';
			},
			'phone' => fn(\PropertyDescriber $d) => $d->label = s("Téléphone"),
			'contactName' => fn(\PropertyDescriber $d) => $d->group = $attributes(Customer::PRO),
			'electronicAddress' => function(\PropertyDescriber $d) use($eCustomer, $attributes) {
				$d->group = ['id' => 'customer-electronic-address'] + $attributes(Customer::PRO);
				$d->labelAfter = \util\FormUi::info(s("L'adresse où le client reçoit ses factures électroniques, souvent son SIREN. Demandez-lui de la confirmer."));
				if($eCustomer->exists() and $eCustomer['electronicAddressDirectory'] !== NULL) {
					$d->default = fn() => $eCustomer['electronicAddressDirectory'];
					$d->after = \util\FormUi::info(s("Adresse trouvée dans l'annuaire"));
				}
			},
			'name*' => fn(\PropertyDescriber $d) => $d->placeholder = s("Ex. : Marché du village"),
			'vatApplication' => function(\PropertyDescriber $d) use($attributes) {
				$d->label = s("TVA appliquée");
				$d->group = $attributes(Customer::PRO);
			},
			'walletEnabled' => fn(\PropertyDescriber $d) => $d->label = s("Activer la cagnotte"),
			'defaultPaymentMethod' => function(\PropertyDescriber $d) {
				$d->placeholder = s("Aucun");
				// Une seule phrase pour la rangée, posée sous elle
				$d->labelAfter = '';
			},
			'discount' => fn(\PropertyDescriber $d) => $d->after = '',
			'color' => fn(\PropertyDescriber $d) => $d->group = ($eCustomer['destination'] === Customer::COLLECTIVE) ? [] : $attributes(Customer::PRO),
			'orderFormEmail' => fn(\PropertyDescriber $d) => $this->describeDocumentEmail($d, s("Devis")),
			'deliveryNoteEmail' => fn(\PropertyDescriber $d) => $this->describeDocumentEmail($d, s("Bons de livraison")),
			'invoiceEmail' => fn(\PropertyDescriber $d) => $this->describeDocumentEmail($d, s("Factures")),
		];

		// customer-write porte les règles de customer.css qui suivent le mode de règlement et le pays de facturation
		$h = '<div class="customer-write">';

			if($head !== []) {
				$h .= $form->layout($eCustomer, [['title' => NULL, 'fields' => $head, 'attributes' => ['class' => $inline.' mb-1']]], $callbacks);
			}

			$h .= '<div class="customer-form-type">';
				$h .= $form->layout($eCustomer, $sections, $callbacks);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une phrase par catégorie sous le choix, rendues ensemble et montrées par la catégorie choisie, comme les cartes.
	 */
	protected function describeCategory(\PropertyDescriber $d, string $action, bool $hasVat): void {

		$d->field = 'segments';

		if($action === 'update') {

			$d->values = [
				Customer::PRIVATE => s("Particulier"),
				Customer::PRO => s("Professionnel"),
			];
			$d->after = \util\FormUi::info(s("Les ventes déjà créées pour ce client ne changent pas."));

		} else {

			$d->values = [
				Customer::PRIVATE => s("Particulier"),
				Customer::PRO => s("Professionnel"),
				Customer::COLLECTIVE => s("Point de vente"),
			];

			$phrases = [];

			if($hasVat) {
				$phrases[Customer::PRIVATE] = s("Les documents de vente de ce client affichent les prix TTC.");
				$phrases[Customer::PRO] = s("Les documents de vente de ce client affichent les prix HT.");
			}

			$phrases[Customer::COLLECTIVE] = s("Un marché, une AMAP ou un autre lieu de vente aux particuliers, par la caisse enregistreuse et sans facture.");

			$d->after = implode('', array_map(
				fn(string $category, string $phrase) => \util\FormUi::info($phrase, self::getCategoryAttributes($category)['class']),
				array_keys($phrases),
				$phrases
			));

		}

	}

	/**
	 * Le libellé nomme le document : le titre de la sous-rubrique dit déjà qu'il s'agit d'adresses e-mail, et son aide
	 * ce que veut dire un champ vide.
	 */
	protected function describeDocumentEmail(\PropertyDescriber $d, string $label): void {

		$d->label = $label;
		$d->prepend = NULL;
		$d->placeholder = NULL;

	}

	public function getSelfConsumptionProductAlert(Customer $eCustomer): string {

		if($eCustomer['hasSelfConsumptionProduct']) {
			return '';
		}

		$eAccountProduct = $eCustomer['eAccountSelfConsumptionProduct'];
		$eFinancialYear = $eCustomer['eFinancialYearSelfConsumption'];
		$class = \account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS;

		if($eFinancialYear->empty()) {

			$content = '<p>'.s("Ce client est déclaré en autoconsommation, mais aucun exercice comptable n'est ouvert. Vous ne pourrez pas saisir la valeur de ses ventes à la clôture.").'</p>';
			$content .= '<p>'.s("Ouvrez un exercice, ou repassez ce client en vente.").'</p>';

		} else if($eAccountProduct->empty()) {

			$content = '<p>'.s("Ce client est déclaré en autoconsommation, mais le compte {account} Production autoconsommée n'existe pas dans votre plan comptable. Vous ne pourrez pas saisir la valeur de ses ventes à la clôture. Ce compte n'existe que dans le plan comptable agricole et dans celui des associations.", ['account' => '<b>'.$class.'</b>']).'</p>';
			$content .= '<p>'.s("Repassez ce client en vente pour libérer ses ventes.").'</p>';

		} else {

			$content = '<p>'.s("Ce client est déclaré en autoconsommation, mais le compte {account} Production autoconsommée est désactivé. Vous ne pourrez pas saisir la valeur de ses ventes à la clôture.", ['account' => '<b>'.$class.'</b>']).'</p>';
			$content .= '<a href="'.\structure\StructureUi::urlConnected('/account/', $eCustomer['structure']).'&classPrefix='.$class.'" class="btn btn-danger" target="_blank">'.s("Réactiver le compte {value}", $class).'</a>';

		}

		return \main\DesignUi::getCallout('danger', $content);

	}

	public function getSelfConsumptionAssociateMissing(\structure\Structure $eStructure): string {

		return '<div class="util-block-info">'.
			'<h3>'.s("Vous n'avez pas enregistré de compte associé").'</h3>'.
			'<p>'.s("L'autoconsommation s'enregistre sur le compte courant de l'associé qui emporte les produits. Créez-en un par associé, en sous-compte du <badge>{account}</badge>.", ['account' => \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS, 'badge' => '<span class="badge badge-accounting">']).'</p>'.
			'<a href="'.\structure\StructureUi::urlConnected('/account/', $eStructure).'" class="btn btn-primary" target="_blank">'.s("Paramétrer mes numéros de compte").'</a>'.
		'</div>';

	}

	public function getSelfConsumptionAccountField(\util\FormUi $form, Customer $eCustomer, \PropertyDescriber $d): string {

		if($eCustomer['isIndividual']) {

			$h = $form->hidden('accountingAccountNumber', \account\AccountSetting::OWNER_S_ACCOUNT_CLASS);
			$h .= '<div class="util-block-info">';
				$h .= '<p>'.s("En entreprise individuelle, la contrepartie est le compte de l'exploitant <badge>{account}</badge>.", ['account' => \account\AccountSetting::OWNER_S_ACCOUNT_CLASS, 'badge' => '<span class="badge badge-accounting">']).'</p>';
			$h .= '</div>';

			return $h;

		}

		if($eCustomer['cAccount']->empty()) {

			// Le message va dans « before », que dynamicField() lit après avoir construit le champ :
			// posé dans le retour, il se retrouverait à l'intérieur de l'input-group, entre l'icône
			// et la saisie.
			$d->before = $this->getSelfConsumptionAssociateMissing($eCustomer['structure']);

		}

		$d->after = $this->getSelfConsumptionAccountAlert($eCustomer);

		new \account\AccountUi()->query($d, $eCustomer['structure']);

		// Les comptes courants d'associé que la garde accepte (`CustomerLib::isSelfConsumptionCounterpart()`) :
		// un champ ne propose pas ce que l'enregistrement rejette.
		$d->autocompleteBody = ['associate' => 1];

		// Sur une chaîne, AccountUi::query() construit un GenericAccount à description nulle
		// (Account.u.php:548) : le libellé se réduit alors au numéro. Retour à la chaîne quand le
		// compte a disparu du plan, FormUi écartant un Element qui n'existe pas (Form.u.php:643).
		$d->autocompleteDefault = fn(Customer $e) => $e['eAccountSelfConsumptionCounterpart']->notEmpty() ?
			$e['eAccountSelfConsumptionCounterpart'] :
			$e['accountingAccountNumber'];

		// Écrase la closure qui nous a menés ici, sans quoi createDynamicField() la rappellerait
		// en boucle. query() la remplace déjà, mais l'invariant serait alors dans un autre paquet.
		$d->field = 'autocomplete';

		return $form->createDynamicField($d, $eCustomer, 'accountingAccountNumber');

	}

	/**
	 * ⚠️ Ne dit la vérité que du compte **enregistré**, jamais de celui que la saisie affiche :
	 * arbitrage rendu, le faire suivre demanderait d'interroger le plan comptable à chaque frappe.
	 * Muet sur un compte absent du plan, le lien « configurer ce compte » n'ayant rien à ouvrir.
	 */
	public function getSelfConsumptionAccountAlert(Customer $eCustomer): string {

		$eAccount = $eCustomer['eAccountSelfConsumptionCounterpart'];

		if($eAccount->empty()) {
			return '';
		}

		if($eAccount['thirdParty']->empty()) {

			return \util\FormUi::info(
				s("Aucun tiers n'est rattaché à ce numéro de compte (<link>configurer ce compte</link>).", [
					'link' => '<a href="'.\structure\StructureUi::urlConnected('/account/:update', $eCustomer['structure']).'&id='.$eAccount['id'].'" target="_blank">',
				])
			);

		}

		if(
			$eCustomer['thirdParty']->empty() or
			$eAccount['thirdParty']->is($eCustomer['thirdParty'])
		) {
			return '';
		}

		// Aucun tiers n'est cliquable : les deux gestes imaginables détruisent, et l'écart est parfois
		// voulu, tout pouvant passer sur le compte courant d'un seul associé. La dernière phrase dit ce
		// que l'écran ne montre pas : ThirdPartyLib::getOrCreateByCustomer() lit $eCustomer['thirdParty']
		// avant tout, et l'import d'un règlement (FecLib::generateSelfConsumptionPaymentData()) pose un
		// compAuxNum vide.
		return \util\FormUi::info(
			s("<p>Ce client est rattaché au tiers {customer}, mais le compte {account} est rattaché au tiers {accountThirdParty}.</p><p><b>L'écriture portera le tiers du client.</b></p>", [
				'customer' => encode($eCustomer['thirdParty']['name']),
				'account' => encode($eAccount['class']),
				'accountThirdParty' => encode($eAccount['thirdParty']['name']),
			])
		);

	}

	public function getGroups(Customer $eCustomer): string {

		$h = '';

		foreach($eCustomer['cGroup?']() as $eCustomerGroup) {
			$eCustomerGroup['structure'] = $eCustomer['structure'];
			$h .= ' '.CustomerGroupUi::link($eCustomerGroup).' ';
		}

		return $h;

	}
	
	public function getLimitFields(\util\FormUi $form, \Element $e): string {

		$h = '<div class="customer-write-restriction">';
			$h .= '<div>';
				$h .= '<fieldset>';
					$h .= '<legend>'.\Asset::icon('check-circle-fill').' '.s("Clients").'</legend>';
					$h .= $form->dynamicField($e, 'limitCustomers');
				$h .= '</fieldset>';
			$h .= '</div>';
			$h .= '<div>';
				$h .= '<fieldset>';
					$h .= '<legend>'.\Asset::icon('check-circle-fill').' '.s("Groupes de clients").'</legend>';
					$h .= $form->dynamicField($e, 'limitGroups');
				$h .= '</fieldset>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;
		
	}

	public static function getLimitAutocomplete(\PropertyDescriber $d, bool $checkType): void {

		$d->autocompleteDefault = fn(\Element $e) => $e['cCustomerLimit'] ?? $e->expects(['cCustomerLimit']);
		$d->placeholder = s("Tapez un nom de client à autoriser");
		$d->autocompleteBody = function(\util\FormUi $form, \Element $e) use ($checkType) {

			$body = [
				'structure' => $e['structure']['id'],
			];

			if($checkType) {
				$body['type'] = $e['type'];
			}

			return $body;

		};
		new \selling\CustomerUi()->query($d, TRUE);
		$d->wrapper = 'limitCustomers';

	}

	public static function getExcludeAutocomplete(\PropertyDescriber $d, bool $checkType): void {

		$d->autocompleteDefault = fn(\Element $e) => $e['cCustomerExclude'] ?? $e->expects(['cCustomerExclude']);
		$d->placeholder = s("Tapez un nom de client à interdire");
		$d->autocompleteBody = function(\util\FormUi $form, \Element $e) use ($checkType) {

			$body = [
				'structure' => $e['structure']['id'],
			];

			if($checkType) {
				$body['type'] = $e['type'];
			}

			return $body;

		};
		new \selling\CustomerUi()->query($d, TRUE);
		$d->wrapper = 'excludeCustomers';

	}

	public function getExcludeFields(\util\FormUi $form, \Element $e): string {

		$h = '<div class="customer-write-restriction">';
			$h .= '<div>';
				$h .= '<fieldset>';
					$h .= '<legend>'.\Asset::icon('x-circle-fill').' '.s("Clients").'</legend>';
					$h .= $form->dynamicField($e, 'excludeCustomers');
				$h .= '</fieldset>';
			$h .= '</div>';
			$h .= '<div>';
				$h .= '<fieldset>';
					$h .= '<legend>'.\Asset::icon('x-circle-fill').' '.s("Groupes de clients").'</legend>';
					$h .= $form->dynamicField($e, 'excludeGroups');
				$h .= '</fieldset>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public function getRestrictions(\Collection $cCustomer, \Collection $cCustomerGroup, ?\Closure $encapsulate = NULL): string {

		if($cCustomer->notEmpty() or $cCustomerGroup->notEmpty()) {

			$list = implode(', ', array_merge(
				$cCustomer->makeArray(fn($eCustomer) => encode($eCustomer->getName())),
				$cCustomerGroup->makeArray(fn($eGroup) => \selling\CustomerGroupUi::link($eGroup))
			));

			return $encapsulate ? $encapsulate($list) : $list;

		} else {
			return '';
		}

	}

	/** Le nombre de clients et de groupes d'une restriction, pour qui ne lit pas les fiches de la structure qui l'a posée. */
	public function getRestrictionsCount(array $customers, array $groups, ?\Closure $encapsulate = NULL): string {

		$counts = [];

		if($customers !== []) {
			$counts[] = p("{value} client", "{value} clients", count($customers));
		}

		if($groups !== []) {
			$counts[] = p("{value} groupe", "{value} groupes", count($groups));
		}

		if($counts === []) {
			return '';
		}

		$list = (count($counts) === 2) ? s("{customers} et {groups}", ['customers' => $counts[0], 'groups' => $counts[1]]) : $counts[0];

		return $encapsulate ? $encapsulate($list) : $list;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Customer::model()->describer($property, [
			'name' => s("Nom"),
			'commercialName' => s("Nom commercial"),
			'firstName' => s("Prénom"),
			'lastName' => s("Nom"),
			'contactName' => s("Nom du contact"),
			'email' => s("Adresse e-mail"),
			'groups' => s("Groupe"),
			'orderFormEmail' => s("Adresse e-mail pour l'envoi des devis"),
			'deliveryNoteEmail' => s("Adresse e-mail pour l'envoi des bons de livraison"),
			'invoiceEmail' => s("Adresse e-mail pour l'envoi des factures"),
			'invoiceCountry' => s("Pays de facturation"),
			'deliveryCountry' => s("Pays de livraison"),
			'invoiceAddress' => s("Adresse de facturation"),
			'deliveryAddress' => s("Adresse de livraison"),
			'category' => s("Type de client"),
			'structure' => s("Ferme"),
			'discount' => s("Remise commerciale"),
			'defaultPaymentMethod' => s("Mode de règlement par défaut"),
			'legalName' => s("Raison sociale"),
			'phone' => s("Numéro de téléphone"),
			'color' => s("Couleur personnalisée"),
			'siret' => s("Numéro d'immatriculation SIRET"),
			'vatNumber' => s("Numéro de TVA intracommunautaire"),
			'vatApplication' => s("Application de la TVA"),
			'walletEnabled' => s("Activer la cagnotte pour ce client"),
			'accountingIgnored' => s("Ignorer ce client pour l'import des opérations en comptabilité"),
			'accountingNature' => s("Nature comptable des ventes de ce client"),
			'accountingAccountNumber' => s("Compte de contrepartie"),
			'electronicAddress' => s("Adresse de facturation électronique"),
		]);

		switch($property) {

			case 'id' :
				$d->autocompleteBody = function(\util\FormUi $form, Customer $e) {
					$e->expects(['structure']);
					return [
						'structure' => $e['structure']->empty() ? NULL : $e['structure']['id']
					];
				};
				new CustomerUi()->query($d);
				break;

			case 'category' :
				$d->field = 'radio';
				$d->values = function(Customer $e) {

					$values = [];
					$values[Customer::PRIVATE] = s("Client particulier");
					$values[Customer::PRO] = s("Client professionnel");

					if($e->exists() === FALSE) {
						$values[Customer::COLLECTIVE] = s("Point de vente pour les particuliers").'<span class="hide-sm-up"><br/></span><span class="hide-xs-down">  </span><small class="color-muted">'.s("(marché, vente à la ferme, AMAP, ...)").'</small><br/><span class="btn btn-xs btn-selling" style="margin-top: 0.5rem">'.\Asset::icon('cash-register').' '.s("Compatible caisse enregistreuse").'</span> <span class="btn btn-xs btn-primary" style="margin-top: 0.5rem">'.\Asset::icon('x-lg').' '.s("Non facturable").'</span>';
					}


					return $values;

				};
				$d->default = function(Customer $e) {
					return $e->empty() ? NULL : ($e['destination'] === Customer::COLLECTIVE ? Customer::COLLECTIVE : $e['type']);
				};
				$d->after = fn(\util\FormUi $form, Customer $e) => $e->offsetExists('id') ? \util\FormUi::info(s("La modification de catégorie n'est pas rétroactive sur les ventes que vous auriez déjà créées pour ce client.")) : '';
				$d->attributes = [
					'callbackRadioAttributes' => fn() => ['oninput' => 'Customer.changeCategory(this)']
				];
				$d->required = TRUE;
				break;

			case 'siret' :
				\main\PlaceUi::querySiret($d, 'delivery');
				break;

			case 'groups' :
				$d->autocompleteDefault = fn(Customer $e) => ($e['cGroup?'] ?? $e->expects(['cGroup?']))();
				$d->autocompleteBody = function(\util\FormUi $form, Customer $e) {
					$e->expects(['structure']);
					return [
						'structure' => $e['structure']['id'],
						'type' => $e['type'],
					];
				};
				new \selling\CustomerGroupUi()->query($d, TRUE);
				$d->wrapper = 'groups';
				break;

			case 'phone' :
				$d->prepend = \Asset::icon('telephone');
				break;

			case 'contactName' :
				$d->prepend = \Asset::icon('person-vcard');
				break;

			case 'legalName' :
				$d->attributes = [
					'placeholder' => s("Ex. : SARL Le Bon Légume"),
				];
				$d->after = \util\FormUi::info(s("Laisser vide si elle est identique au nom commercial"));
				break;

			case 'email' :
				$d->prepend = \Asset::icon('at');
				break;

			case 'orderFormEmail' :
			case 'deliveryNoteEmail' :
			case 'invoiceEmail' :

				$label = match($property) {
					'orderFormEmail' => s("Devis"),
					'deliveryNoteEmail' => s("Bons de livraison"),
					'invoiceEmail' => s("Factures")
				};

				$d->prepend = \util\FormUi::info($label);
				$d->placeholder = s("Utiliser l'adresse e-mail par défaut");
				// Le champ est un texte pour admettre plusieurs adresses, le clavier du téléphone reste celui des adresses
				$d->attributes['inputmode'] = 'email';
				break;

			case 'deliveryCountry' :
				$d->values = fn(Customer $e) => \user\Country::form();
				$d->required = TRUE;
				$d->attributes = fn(\util\FormUi $form, Customer $e) => [
					'group' => is_array(\user\Country::form()),
					'onchange' => 'Customer.changeDeliveryCountry(this)'
				];
				break;

			case 'invoiceCountry' :
				$d->values = fn(Customer $e) => \user\Country::form();
				$d->required = TRUE;
				$d->attributes = fn(\util\FormUi $form, Customer $e) => [
					'group' => is_array(\user\Country::form())
				];
				break;

			case 'discount' :
				$d->unit = s("%");
				$d->after = \util\FormUi::info(s("Si vous modifiez la remise commerciale, elle s'appliquera automatiquement à toutes les futures ventes créées pour ce client."));
				break;

			case 'defaultPaymentMethod' :
				$d->values = fn(Customer $e) => \payment\MethodUi::getValuesByCustomer($e['cPaymentMethod'] ?? $e->expects(['cPaymentMethod']), $e);
				$d->placeholder = s("Non défini");
				$d->labelAfter = \util\FormUi::info(s("Ce mode de règlement sera associé par défaut aux ventes créées pour ce client"));
				$d->after = function(\util\FormUi $form, Customer $e) {

					if($e->acceptEnableWallet() === FALSE) {
						return '';
					}

					$h = '<div class="util-block-info customer-write-wallet-alert mt-1">';
						$h .= s("La cagnotte de ce client n'est pas activée. Nous l'activerons au premier paiement que vous enregistrerez par cagnotte.");
					$h .= '</div>';

					return $h;

				};

				break;

			case 'walletEnabled' :
				$d->field = 'yesNo';
				$d->default = FALSE;
				break;

			case 'accountingIgnored' :
				$d->field = 'yesNo';
				$d->default = fn(Customer $e) => ($e['accountingIgnoredAt'] !== NULL);
				$d->labelAfter = \util\FormUi::info(s("Ni ses ventes ni ses règlements ne vous seront proposés dans la précomptabilité"));
				break;

			case 'accountingNature' :
				$d->field = 'radio';
				$d->required = TRUE;
				$d->values = [
					'' => s("Vente"),
					Customer::SELF_CONSUMPTION => s("Autoconsommation").'<div class="color-muted" style="font-weight: normal;">'.s("Les produits prélevés sans être payés s'enregistrent en <badge>{account} Production autoconsommée</badge>.", ['account' => \account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS, 'badge' => '<span class="badge badge-accounting">']).'</div>',
				];
				$d->default = fn(Customer $e) => ($e['accountingNature'] ?? '');
				$d->labelAfter = \util\FormUi::info(s("Ce choix ne modifie pas les ventes déjà comptabilisées"));
				$d->attributes['onchange'] = 'Customer.changeAccountingNature(this)';
				break;

			case 'accountingAccountNumber' :
				$d->wrapper = 'accountingAccountNumber';
				$d->field = fn(\util\FormUi $form, Customer $e, string $property, \PropertyDescriber $d) => new CustomerUi()->getSelfConsumptionAccountField($form, $e, $d);
				$d->labelAfter = fn(Customer $e) => $e['isIndividual'] ? '' : \util\FormUi::asterisk();
				$d->group = fn(Customer $e) => ($e['accountingNature'] === NULL) ? ['class' => 'hide'] : [];
				break;

			case 'electronicAddress':
				$d->prepend = \Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 1rem;']);
				$d->labelAfter = \util\FormUi::info(s("L'adresse de facturation électronique correspond souvent au SIREN de votre client, mais vous devez lui en demander confirmation."));
				break;

			case 'vatApplication' :
				$d->required = TRUE;
				$d->field = 'select';
				$d->values = [
					Customer::NORMAL => s("Standard"),
					Customer::INTRACOM => s("Autoliquidation intracommunautaire"),
					Customer::EXTRACOM => s("Exonération à l'exportation hors de l'Union européenne"),
				];
				break;

		}

		return $d;

	}

}
?>
