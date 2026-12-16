<?php
namespace amap;

/**
 * « Ajouter depuis mes clients » : le choix de la structure quand plusieurs de celles que le bureau
 * administre livrent l'AMAP, puis la liste de ses particuliers à cocher, pesée au-dessus.
 */
class CustomerLinkUi {

	public function __construct() {
		\Asset::js('amap', 'customerLink.js');
	}

	public static function urlCreate(\structure\Structure $eStructureAmap): string {
		return '/amap/customerLink:create?structure='.$eStructureAmap['id'];
	}

	/**
	 * Le lien se montre quand `CustomerLinkLib::fillAddable()` l'a ouvert : seuls le tableau de bord,
	 * la liste des adhérents vide et le panneau « Ajouter un adhérent » le lisent, et les autres rendus
	 * de ces écrans ne le portent pas.
	 */
	public static function hasButton(\structure\Structure $eStructureAmap): bool {
		return ($eStructureAmap['addFromProducer'] ?? FALSE);
	}

	/** Le bouton, à côté de « Ajouter un adhérent ». */
	public static function getButton(\structure\Structure $eStructureAmap, string $class): string {

		if(self::hasButton($eStructureAmap) === FALSE) {
			return '';
		}

		return '<a href="'.self::urlCreate($eStructureAmap).'" class="'.$class.'">'.s("Ajouter depuis mes clients").'</a>';

	}

	/**
	 * La question courte qui précède la liste, quand plusieurs structures du bureau livrent l'AMAP. Celle
	 * qui porte seule des particuliers à ajouter est cochée d'avance ; une structure sans particulier à
	 * ajouter ne se coche pas.
	 */
	public function choose(\structure\Structure $eStructureAmap, \Collection $cStructure): \Panel {

		$values = [];
		$addables = [];

		foreach($cStructure as $eStructure) {

			$label = '<b>'.encode($eStructure['name']).'</b>';

			if($eStructure['legalCity'] !== NULL) {
				$label .= '<br/><span class="util-annotation">'.encode($eStructure['legalCity']).'</span>';
			}

			$addable = ($eStructure['addable'] > 0);

			if($addable === FALSE) {
				$label = \util\FormUi::radioOption($label, s("Aucun particulier à ajouter"));
			} else {
				$addables[] = $eStructure['id'];
			}

			$values[$eStructure['id']] = [
				'value' => $eStructure['id'],
				'label' => $label,
				'attributes' => $addable ? [] : ['disabled' => 'disabled']
			];

		}

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/customerLink:create', ['method' => 'get']);

			$h .= $form->hidden('structure', $eStructureAmap);
			$h .= $form->hidden('choose', 1);

			$h .= $form->group(
				s("De quelle structure ajoutez-vous les clients ?"),
				$form->radios('producer', $values, (count($addables) === 1) ? $addables[0] : NULL, ['required' => TRUE])
			);

			$h .= $form->group(
				content: $form->submit(s("Continuer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-customer-link-choose',
			width: \Panel::SHORT,
			title: s("Ajouter depuis mes clients"),
			subTitle: \structure\StructureUi::getPanelHeader($eStructureAmap),
			body: $h
		);

	}

	/**
	 * La liste des particuliers de la structure qui peuvent devenir adhérents, sous la pesée de ce qui
	 * est coché. Rien n'est coché à l'ouverture : le bureau choisit chaque adhérent. Les jetons filtrent
	 * la liste sans rien décocher : une case cochée sous un groupe le reste sous un autre.
	 */
	public function create(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, int $structures, \Collection $cCustomerAddable, \Collection $cCustomerGroup, Configuration $eConfiguration, int $households): \Panel {

		$eCustomerGroupFirst = $cCustomerGroup->empty() ? new \selling\CustomerGroup() : $cCustomerGroup->first();
		$groups = $cCustomerGroup->getIds();

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/customerLink:doCreate', ['data-weigh' => '/amap/customerLink:weigh']);

			$h .= $form->hidden('structure', $eStructureAmap);
			$h .= $form->hidden('producer', $eStructureProducer);

			if($cCustomerAddable->notEmpty()) {
				$h .= $this->getWeigh($eStructureAmap, $eStructureProducer, $structures, new \Collection(), $eConfiguration, $households);
			}

			$h .= '<h4 class="mt-2">'.encode($eStructureProducer['name']).'</h4>';

			if($cCustomerAddable->empty()) {
				$h .= \main\DesignUi::getBlockEmpty(s("Aucun particulier à ajouter"));
			} else {

				if($cCustomerGroup->notEmpty()) {
					$h .= $this->getChips($cCustomerGroup, $cCustomerAddable, $groups);
				}

				$h .= $this->getList($cCustomerAddable, $eCustomerGroupFirst, $groups);

			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-customer-link',
			back: ($structures > 1) ? self::urlCreate($eStructureAmap) : NULL,
			title: s("Ajouter depuis mes clients"),
			subTitle: \structure\StructureUi::getPanelHeader($eStructureAmap),
			body: $h
		);

	}

	/** Un jeton par groupe de particuliers, puis ceux qui ne sont dans aucun ; le premier est ouvert. */
	protected function getChips(\Collection $cCustomerGroup, \Collection $cCustomerAddable, array $groups): string {

		$counts = array_fill_keys($groups, 0);
		$others = 0;

		foreach($cCustomerAddable as $eCustomer) {

			$in = array_values(array_intersect($eCustomer['groups'], $groups));

			foreach($in as $group) {
				$counts[$group]++;
			}

			if($in === []) {
				$others++;
			}

		}

		$h = '';

		$first = TRUE;

		foreach($cCustomerGroup as $eCustomerGroup) {
			$h .= \main\DesignUi::getChip('a', encode($eCustomerGroup['name']).' '.\main\DesignUi::getCounter($counts[$eCustomerGroup['id']]), $first, ['link'], attributes: ['data-group' => $eCustomerGroup['id'], 'onclick' => 'AmapCustomerLink.filter(this)']);
			$first = FALSE;
		}

		if($others > 0) {
			$h .= \main\DesignUi::getChip('a', s("Autres particuliers").' '.\main\DesignUi::getCounter($others), states: ['link'], attributes: ['data-group' => 'others', 'onclick' => 'AmapCustomerLink.filter(this)']);
		}

		return \main\DesignUi::getChips($h, class: 'mb-1');

	}

	/**
	 * La liste à cocher, dans la forme de celle des adhérents. Sans groupe, rien n'est filtré ; avec,
	 * seules les lignes du premier groupe se montrent à l'ouverture.
	 */
	protected function getList(\Collection $cCustomerAddable, \selling\CustomerGroup $eCustomerGroupFirst, array $groups): string {

		\Asset::css('amap', 'customer.css');

		$h = '<div class="util-table util-table-even amap-customers amap-customers-batch util-table-stack util-table-stack-compact util-list-cards util-table-middle">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>';
					$h .= \main\DesignUi::getCheckbox('label', new \util\FormUi()->inputCheckbox(NULL, '1', [
						'id' => 'amap-customer-link-all',
						'oninput' => 'AmapCustomerLink.toggleAll(this)'
					]));
					// Le libellé de la liste des adhérents (`CustomerUi::getList()`), pour la même raison : au
					// téléphone, la tête ne garde que la case, que rien ne nommerait.
					$h .= '<label for="amap-customer-link-all" class="hide-md-up">'.s("Tout sélectionner").'</label>';
				$h .= '</div>';
				$h .= '<div>'.s("Client").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cCustomerAddable as $eCustomer) {

				$in = array_values(array_intersect($eCustomer['groups'], $groups));
				$shown = ($eCustomerGroupFirst->empty() or in_array($eCustomerGroupFirst['id'], $in));

				$h .= '<div class="util-table-row'.($shown ? '' : ' hide').'" data-groups="'.(($in === []) ? 'others' : implode(' ', $in)).'">';
					$h .= '<div class="amap-customers-select">';
						$h .= \main\DesignUi::getCheckbox('label', new \util\FormUi()->inputCheckbox('customers[]', $eCustomer['id'], [
							'oninput' => 'AmapCustomerLink.weigh(this)'
						]));
					$h .= '</div>';
					$h .= '<div class="amap-customers-name">';
						$h .= '<span class="util-list-subject">'.encode($eCustomer->getName()).'</span>';
						$h .= '<div class="util-annotation">'.(($eCustomer['email'] === NULL) ? s("sans adresse e-mail") : encode($eCustomer['email'])).'</div>';
					$h .= '</div>';
					$h .= '<div></div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La pesée de ce qui est coché, recomposée par le serveur à chaque case (`weigh`). La structure se
	 * nomme quand plusieurs structures du bureau livrent l'AMAP : « vos fiches » ne dirait plus lesquelles.
	 * Sans case cochée, le bouton ne propose pas d'en ajouter zéro : il se grise sous un libellé sans nombre.
	 */
	public function getWeigh(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, int $structures, \Collection $cCustomerSelected, Configuration $eConfiguration, int $households): string {

		$selected = $cCustomerSelected->count();
		$withoutEmail = $cCustomerSelected->find(fn(\selling\Customer $eCustomer) => $eCustomer['email'] === NULL)->count();

		$named = ($structures > 1);
		$structure = encode($eStructureProducer['name']);

		if($selected === 0) {
			$title = s("Aucun client coché");
		} else {
			$title = p("Ajouter {value} adhérent", "Ajouter {value} adhérents", $selected);
		}

		$consequences = [];
		$rest = [];

		if($selected > 0) {

			$clients = $named ?
				p("{value} client de la structure {structure}", "{value} clients de la structure {structure}", $selected, ['structure' => $structure]) :
				p("{value} client", "{value} clients", $selected);

			$consequences[] = [
				'icon' => 'person-plus',
				'text' => p("<b>{clients}</b> devient adhérent de l'AMAP.", "<b>{clients}</b> deviennent adhérents de l'AMAP.", $selected, ['clients' => $clients])
			];

			if($withoutEmail > 0) {
				$consequences[] = [
					'icon' => 'envelope-x',
					'text' => p("<b>{value} sans adresse e-mail</b> ne pourra être invité qu'une fois son adresse ajoutée.", "<b>{value} sans adresse e-mail</b> ne pourront être invités qu'une fois leur adresse ajoutée.", $withoutEmail)
				];
			}

			$consequences = array_merge($consequences, MembershipRequestUi::getCapacityConsequences($eConfiguration, $households + $selected));

			$rest[] = s("Aucun e-mail ne part.");

		}

		$rest[] = $named ?
			s("Les fiches et les groupes de clients de la structure {value} ne changent pas.", $structure) :
			s("Vos fiches et vos groupes de clients ne changent pas.");

		$action = new \util\FormUi()->submit(($selected === 0) ? s("Ajouter les adhérents") : $title, [
			'class' => 'btn btn-secondary',
			'disabled' => ($selected === 0) ? TRUE : NULL
		]);

		return '<div id="amap-customer-link-weigh" class="mb-2">'.\main\DesignUi::getWeigh('info', 'person-plus', $title, NULL, $consequences, $rest, ($selected > 0) ? TRUE : NULL, $action).'</div>';

	}

}
?>
