<?php
namespace selling;

class CustomerGroupUi {

	public function __construct() {

		\Asset::css('selling', 'customer.css');
		\Asset::js('selling', 'customer.js');

	}

	public static function url(\structure\Structure $eStructure): string {
		return '/selling/customerGroup:manage?structure='.$eStructure['id'];
	}

	public static function link(CustomerGroup $eCustomerGroup, string $class = ''): string {
		return '<a href="/selling/customerGroup:get?id='.$eCustomerGroup['id'].'" class="badge'.($class === '' ? '' : ' '.$class).'" style="'.\util\ColorUi::getBadgeStyle($eCustomerGroup['color']).'">'.encode($eCustomerGroup['name']).'</a>';
	}

	public function query(\PropertyDescriber $d, bool $multiple = FALSE) {

		$d->prepend = \Asset::icon('people-fill');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Choisissez un groupe");
		$d->multiple = $multiple;
		$d->wrapper = 'group';

		$d->autocompleteUrl = '/selling/customerGroup:query';
		$d->autocompleteResults = function(CustomerGroup|\Collection $e) {
			return self::getAutocomplete($e);
		};

		$d->attributes = [
			'data-autocomplete-id' => 'group'
		];

	}

	public static function getAutocomplete(CustomerGroup $eCustomerGroup): array {

		\Asset::css('media', 'media.css');

		$item = '<div>'.encode($eCustomerGroup['name']).'</div>';

		return [
			'value' => $eCustomerGroup['id'],
			'itemHtml' => $item,
			'itemText' => $eCustomerGroup['name']
		];

	}

	public static function getAutocompleteCreate(\structure\Structure $eStructure): array {

		$item = \Asset::icon('plus-circle');
		$item .= '<div>'.s("Ajouter un groupe").'</div>';

		return [
			'type' => 'link',
			'link' => '/selling/customerGroup:create?structure='.$eStructure['id'],
			'itemHtml' => $item
		];

	}

	public function getOne(CustomerGroup $eCustomerGroup, \Collection $cCustomer, \Collection $cGrid, \Collection $cCustomerGroup): string {

		$h = '<div class="tabs tabs-h" id="group-tabs-wrapper" onrender="'.encode('Lime.Tab.restore(this, "sales")').'">';

			$h .= '<div class="tabs-item">';
				$h .= \main\DesignUi::getTabItem('sales', s("Clients").' '.\main\DesignUi::getCounter($cCustomer->count(), 'solid'), TRUE);
				$h .= \main\DesignUi::getTabItem('grid', s("Prix personnalisés").' '.\main\DesignUi::getCounter($cGrid->count(), 'solid'));
			$h .= '</div>';

			$h .= '<div>';
				$h .= '<div data-tab="sales" class="tab-panel selected">';

					$hide = ['sales', 'actions'];
					if($eCustomerGroup['type'] === CustomerGroup::PRO) {
						$hide[] = 'wallet';
					}

					// Le groupe de la fiche, posé comme recherche, ne se répète pas sous chaque client.
					$h .= new CustomerUi()->getList($eCustomerGroup['structure'], $cCustomer, $cCustomerGroup, search: new \Search(['group' => $eCustomerGroup]), hide: $hide);

				$h .= '</div>';

				$h .= '<div data-tab="grid" class="tab-panel">';
					$h .= new \selling\GridUi()->getGridByGroup($eCustomerGroup, $cGrid);
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getMenu(CustomerGroup $eCustomerGroup): string {

		$items = '<a href="/selling/customerGroup:update?id='.$eCustomerGroup['id'].'" class="dropdown-item">'.s("Modifier le groupe").'</a> ';
		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<a data-ajax="/selling/customerGroup:doDelete" post-id="'.$eCustomerGroup['id'].'" data-confirm="'.s("Voulez-vous réellement supprimer ce groupe de clients. Continuer ?").'" class="dropdown-item">'.s("Supprimer le groupe").'</a>';

		return \main\DesignUi::getGear($items, encode($eCustomerGroup['name']));

	}

	public function getManage(\structure\Structure $eStructure, \Collection $cCustomerGroup): string {

		$h = '';

		if($cCustomerGroup->empty()) {

			$h .= '<div class="util-block-info">';
				$h .= '<p>'.s("Vous pouvez créer des groupes pour réunir vos clients selon vos canaux de commercialisation. Un groupe vous permet de créer une vente pour chacun de ses clients en une seule fois, et de retrouver plus vite vos clients dans la liste.").'</p>';
				$h .= '<p>'.s("Par exemple, si vous avez plusieurs AMAP, vous pouvez créer un groupe pour chaque AMAP.").'</p>';
				$h .= '<a href="/selling/customerGroup:create?structure='.$eStructure['id'].'" class="btn btn-secondary">'.s("Créer un premier groupe de clients").'</a>';
			$h .= '</div>';

		} else {

			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.self::p('name')->label.'</th>';
						$h .= '<th>'.self::p('type')->label.'</th>';
						$h .= '<th class="text-end">'.s("Clients").'</th>';
						$h .= '<th class="text-end hide-xs-down">'.s("Prix<br/>personnalisés").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

				foreach($cCustomerGroup as $eCustomerGroup) {

					$h .= '<tr>';
						$h .= '<td class="td-min-content">';
							$h .= self::link($eCustomerGroup);
						$h .= '</td>';
						$h .= '<td>';
							$h .= self::p('type')->values[$eCustomerGroup['type']];
						$h .= '</td>';
						$h .= '<td class="text-end">';
							$h .= $eCustomerGroup['customers'];
						$h .= '</td>';
						$h .= '<td class="text-end hide-xs-down">';
							if($eCustomerGroup['prices'] > 0) {
								$h .= p("{value} prix", "{value} prix", $eCustomerGroup['prices']);
							} else {
								$h .= '-';
							}
						$h .= '</td>';
						$h .= '<td class="text-end" style="white-space: nowrap">';
							$h .= $this->getMenu($eCustomerGroup);
						$h .= '</td>';
					$h .= '</tr>';
				}
				$h .= '</tbody>';
			$h .= '</table>';

		}

		return $h;

	}

	public function create(\structure\Structure $eStructure): \Panel {

		$eCustomerGroup = new CustomerGroup();

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/customerGroup:doCreate');

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->dynamicGroups($eCustomerGroup, ['name*', 'type*', 'color']);
			$h .= $form->group(
				content: $form->submit(s("Ajouter"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-group-create',
			title: s("Ajouter un nouveau groupe de clients"),
			body: $h
		);

	}

	public function update(CustomerGroup $eCustomerGroup): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/customerGroup:doUpdate');

			$h .= $form->hidden('id', $eCustomerGroup['id']);
			$h .= $form->dynamicGroups($eCustomerGroup, ['name', 'color']);
			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-group-update',
			title: s("Modifier un groupe de clients"),
			body: $h
		);

	}

	public static function getLimitAutocomplete(\PropertyDescriber $d, bool $checkType): void {

		$d->autocompleteDefault = fn(\Element $e) => $e['cGroupLimit'] ?? $e->expects(['cGroupLimit']);
		$d->placeholder = s("Tapez un nom de groupe de clients à autoriser");
		$d->autocompleteBody = function(\util\FormUi $form, \Element $e) use ($checkType) {

			$body = [
				'structure' => $e['structure']['id'],
			];

			if($checkType) {
				$body['type'] = $e['type'];
			}

			return $body;

		};
		new \selling\CustomerGroupUi()->query($d, TRUE);
		$d->wrapper = 'limitGroups';

	}

	public static function getExcludeAutocomplete(\PropertyDescriber $d, bool $checkType): void {

		$d->autocompleteDefault = fn(\Element $e) => $e['cGroupExclude'] ?? $e->expects(['cGroupExclude']);
		$d->placeholder = s("Tapez un nom de groupe de clients à interdire");
		$d->autocompleteBody = function(\util\FormUi $form, \Element $e) use ($checkType) {

			$body = [
				'structure' => $e['structure']['id'],
			];

			if($checkType) {
				$body['type'] = $e['type'];
			}

			return $body;

		};
		new \selling\CustomerGroupUi()->query($d, TRUE);
		$d->wrapper = 'excludeGroups';

	}

	public static function p(string $property): \PropertyDescriber {

		$d = CustomerGroup::model()->describer($property, [
			'name' => s("Nom"),
			'type' => s("Clientèle"),
			'color' => s("Couleur"),
			'fqn' => s("Nom qualifié")
		]);

		switch($property) {

			case 'color' :
				$d->labelAfter = \util\FormUi::info(s("Choisissez une couleur plutôt sombre pour que le nom du groupe reste lisible."));
				break;

			case 'type' :
				$d->values = [
					CustomerGroup::PRO => s("Professionnels"),
					CustomerGroup::PRIVATE => s("Particuliers")
				];
				break;

		}

		return $d;

	}


}
?>
