<?php
namespace network;

/**
 * Les fermes qu'un réseau suit, vues par son équipe : la liste de l'onglet « Fermes », la fiche d'une ferme et ses
 * formulaires. Une ferme rattachée au réseau porte le nom de sa structure et ne s'écrit pas ici.
 */
class ProducerUi {

	public function __construct() {

		\Asset::js('network', 'network.js');

	}

	public static function url(Producer $e): string {

		return '/groupe/'.$e['community']['id'].'/ferme/'.$e['id'];

	}

	public static function urlList(\structure\Structure $eStructure, string $status = Producer::ACTIVE): string {

		return '/groupe/'.$eStructure['id'].'/membres/fermes'.($status === Producer::INACTIVE ? '?status='.Producer::INACTIVE : '');

	}

	/**
	 * Le nom d'une ferme, échappé, suivi du logo quand elle est rattachée au réseau (`ProducerLib::fillLinked()`) : elle
	 * est alors sur Ouvretaferme.
	 */
	public static function getNameEncoded(Producer $eProducer): string {

		$eProducer->expects(['name', 'linked']);

		return $eProducer['linked'] ? \main\DesignUi::getOtfName(encode($eProducer['name'])) : encode($eProducer['name']);

	}

	/**
	 * Le nom d'une ferme en lien vers sa fiche, son code postal en annotation, et la marque d'une ancienne ferme.
	 */
	public static function getLink(Producer $eProducer, \structure\Structure $eStructure): string {

		$eProducer['community'] = $eStructure;

		$h = '<a href="'.self::url($eProducer).'" class="community-stack-farm-link">'.self::getNameEncoded($eProducer).'</a>';

		if($eProducer['postcode'] !== NULL) {
			$h .= ' <span class="util-annotation">'.encode($eProducer['postcode']).'</span>';
		}

		if($eProducer['status'] === Producer::INACTIVE) {
			$h .= ' <span class="badge badge-neutral">'.s("parmi les anciennes").'</span>';
		}

		return $h;

	}

	public static function getCreate(\structure\Structure $eStructure): string {

		return '<a href="/network/producer:create?community='.$eStructure['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter une ferme").'</a>';

	}

	// Il se pose sur la ligne du titre de la liste (`getList()`), forme de `PersonUi::getFilters()`.
	protected function getFilters(\structure\Structure $eStructure, array $counts, string $status): string {

		if($counts[Producer::INACTIVE] === 0) {
			return '';
		}

		$h = '';

		foreach([Producer::ACTIVE => s("Dans le réseau"), Producer::INACTIVE => s("Anciennes")] as $key => $label) {
			$h .= \main\DesignUi::getFilterOption($label, ['href' => self::urlList($eStructure, $key)], $status === $key, (string)$counts[$key]);
		}

		return \main\DesignUi::getFilterOptions($h);

	}

	/**
	 * Les fermes du réseau, une table par nom, sur les colonnes de l'annuaire. Le logo suit le nom d'une ferme rattachée,
	 * qui se rattache elle-même. Le titre et le filtre se posent dès qu'une ferme est ancienne, liste vide comprise :
	 * c'est le chemin vers les anciennes.
	 */
	public function getList(\structure\Structure $eStructure, \Collection $cProducer, array $counts, string $status): string {

		$h = '';

		$filters = $this->getFilters($eStructure, $counts, $status);

		if($filters !== '') {
			$h .= \main\DesignUi::getTitle('h3', match($status) {
				Producer::ACTIVE => s("Les fermes du réseau"),
				Producer::INACTIVE => s("Les anciennes fermes du réseau")
			}, $filters);
		}

		if($cProducer->empty()) {

			$h .= '<div class="util-empty">'.match($status) {
				Producer::ACTIVE => s("Le réseau ne suit encore aucune ferme."),
				Producer::INACTIVE => s("Aucune ferme n'a quitté le réseau.")
			}.'</div>';

			return $h;

		}

		$h .= '<table class="tr-even util-table-stack util-list-cards community-stack-table">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Ferme").'</th>';
					$h .= '<th>'.s("Personnes").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Ajoutée").'</th>';
					$h .= '<th class="hide-sm-down"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cProducer as $eProducer) {

					$url = self::url($eProducer);

					$h .= '<tr>';

						$h .= '<td class="util-list-subject">';
							$h .= '<a href="'.$url.'" class="util-button">'.self::getNameEncoded($eProducer).'</a>';
							if($eProducer['postcode'] !== NULL) {
								$h .= '<div class="util-annotation">'.encode($eProducer['postcode']).'</div>';
							}
						$h .= '</td>';

						$h .= '<td class="community-stack-full'.($eProducer['cPerson']->empty() ? ' hide-sm-down' : '').'">';
							foreach($eProducer['cPerson'] as $ePerson) {
								$h .= '<div>'.$this->getPersonLink($ePerson, $eStructure, $eProducer).'</div>';
							}
						$h .= '</td>';

						$h .= '<td class="td-min-content hide-sm-down">';
							$h .= '<span class="util-annotation">'.\util\DateUi::numeric($eProducer['createdAt'], \util\DateUi::DATE).'</span>';
						$h .= '</td>';

						// Le chevron n'a pas de jumeau au bureau : le nom y ouvre la fiche sans couvrir le rang, qui garde ses liens
						// et sa roue, et le CSS ne peut pas faire du lien du nom celui qui couvre le rang au téléphone.
						$h .= '<td class="td-min-content hide-md-up util-table-stack-action">';
							$h .= '<a href="'.$url.'" class="util-link-cover">'.\Asset::icon('chevron-right').'</a>';
						$h .= '</td>';

						$h .= '<td class="td-min-content text-end hide-sm-down">';
							$h .= $this->getGear($eProducer);
						$h .= '</td>';

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Une personne d'une ferme : un membre ouvre sa fiche de membre, les autres la fiche que le réseau tient. Une ancienne
	 * personne d'une ferme du réseau en porte la marque ; sur une ancienne ferme, la fiche le dit déjà pour toutes.
	 */
	protected function getPersonLink(Person $ePerson, \structure\Structure $eStructure, Producer $eProducer): string {

		if($ePerson['member']->notEmpty()) {
			return '<a href="/structure/member:show?id='.$ePerson['member']['id'].'" class="community-stack-farm-link">'.PersonUi::getNameWithLogo($ePerson).'</a>';
		}

		$ePerson['community'] = $eStructure;

		$h = '<a href="'.PersonUi::url($ePerson).'" class="community-stack-farm-link">'.PersonUi::getNameWithLogo($ePerson).'</a>';

		if(
			$eProducer['status'] === Producer::ACTIVE and
			$ePerson['status'] === Person::INACTIVE
		) {
			$h .= ' <span class="badge badge-neutral">'.s("parmi les anciens").'</span>';
		}

		return $h;

	}

	/**
	 * Corriger et retirer une ferme que le réseau tient, pour toute l'équipe ; une ferme rattachée et une ancienne ferme
	 * n'ont aucun geste.
	 */
	protected function getGestures(Producer $eProducer, \Closure $render): array {

		$gestures = [];

		if($eProducer->acceptUpdate()) {
			$gestures['update'] = $render(s("Modifier"), 'href="/network/producer:update?id='.$eProducer['id'].'"');
		}

		if($eProducer->acceptUpdateStatus()) {
			$gestures['retire'] = $render(s("Retirer du réseau"), 'data-ajax="/network/producer:doUpdateStatus" post-id="'.$eProducer['id'].'" post-status="'.Producer::INACTIVE.'" data-confirm="'.encode(s("{name} passera parmi les anciennes fermes. Sa fiche est gardée, rien n'est supprimé.", ['name' => $eProducer['name']])).'"');
		}

		return $gestures;

	}

	protected function getGear(Producer $eProducer): string {

		$gestures = $this->getGestures($eProducer, fn(string $label, string $attributes) => '<a '.$attributes.' class="dropdown-item">'.$label.'</a>');

		if($gestures === []) {
			return '';
		}

		return \main\DesignUi::getGear(implode('', $gestures), encode($eProducer['name']));

	}

	public function getTitle(Producer $eProducer, int $level = 1): string {

		$state = match($eProducer['status']) {
			Producer::ACTIVE => '',
			Producer::INACTIVE => '<span class="badge badge-neutral">'.s("parmi les anciennes").'</span>'
		};

		$gestures = $this->getGestures($eProducer, fn(string $label, string $attributes) => '<a '.$attributes.' class="btn btn-outline-secondary">'.$label.'</a>');

		return \main\DesignUi::getPageHeader(
			self::getNameEncoded($eProducer),
			state: $state,
			back: self::urlList($eProducer['community'], $eProducer['status']),
			tools: implode(' ', $gestures),
			backLabel: s("Fermes"),
			level: $level
		);

	}

	public function getOne(Producer $eProducer): string {

		$h = '';

		if($eProducer['status'] === Producer::INACTIVE) {
			$h .= \main\DesignUi::getCallout('info', s("{name} n'apparait plus parmi les fermes du réseau. Sa fiche est gardée, et revient si vous ajoutez de nouveau cette ferme.", ['name' => encode($eProducer['name'])]));
		}

		$items = \main\DesignUi::getRecordItem(s("Code postal"), $eProducer['postcode'] === NULL ? \util\TextUi::none() : encode($eProducer['postcode']));
		$items .= \main\DesignUi::getRecordItem(s("Pays"), $eProducer['country']->empty() ? \util\TextUi::none() : encode($eProducer['country']['name']));

		$persons = '<div>';
			foreach($eProducer['cPerson'] as $ePerson) {
				$persons .= '<div>'.$this->getPersonLink($ePerson, $eProducer['community'], $eProducer).'</div>';
			}
		$persons .= '</div>';

		$items .= \main\DesignUi::getRecordItem(
			($eProducer['cPerson']->count() > 1) ? s("Personnes") : s("Personne"),
			$eProducer['cPerson']->empty() ? \util\TextUi::none() : $persons
		);

		$created = \util\DateUi::numeric($eProducer['createdAt'], \util\DateUi::DATE);

		if($eProducer['linked']) {

			$items .= \main\DesignUi::getRecordItem(s("Rattachée au réseau le"), $created);

		} else {

			if($eProducer['createdBy']->notEmpty()) {
				$created .= '<div class="util-annotation">'.s("par {name}", ['name' => $eProducer['createdBy']->getName()]).'</div>';
			}

			$items .= \main\DesignUi::getRecordItem(s("Fiche créée le"), $created);

		}

		$h .= \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', class: 'mb-2');

		return $h;

	}

	/**
	 * « Nouvelle ferme ». Une ferme du même nom et du même code postal, active ou ancienne, est nommée sous les champs
	 * sans bloquer : « Choisir » la reprend, « Créer quand même » en fait une seconde.
	 */
	public function create(Producer $eProducer): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/network/producer:doCreate', ['id' => 'network-producer-create', 'autocomplete' => 'off']);

			$h .= $form->hidden('community', $eProducer['community']);

			if($eProducer['ePerson']->notEmpty()) {
				$h .= $form->hidden('person', $eProducer['ePerson']);
			}

			$h .= $form->dynamicGroups($eProducer, ['name', 'postcode', 'country']);

			if($eProducer['eProducerDuplicate']->notEmpty()) {

				$eProducerDuplicate = $eProducer['eProducerDuplicate'];

				$h .= $form->hidden('force', 1);
				$h .= $form->group(content: '<div class="util-block-warning mt-1">'.$this->getDuplicate($eProducerDuplicate).'</div>');
				$h .= $form->group(content: \main\DesignUi::getActionBar($this->getChoose($eProducerDuplicate, $eProducer['ePerson']), $form->submit(s("Créer quand même"), ['class' => 'btn btn-outline-primary'])));

			} else {

				$h .= $form->group(
					content: $form->submit(s("Ajouter"))
				);

			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-network-producer-create',
			title: s("Nouvelle ferme"),
			body: $h
		);

	}

	protected function getDuplicate(Producer $eProducer): string {

		$farm = '<a href="'.self::url($eProducer).'">'.encode($eProducer['name']).'</a>';

		if($eProducer['postcode'] !== NULL) {
			$farm = s("{farm} ({postcode})", ['farm' => $farm, 'postcode' => encode($eProducer['postcode'])]);
		}

		if($eProducer['cPerson']->notEmpty()) {

			$persons = $eProducer['cPerson']->makeArray(fn(Person $ePerson) => PersonUi::getNameEncoded($ePerson));
			$last = array_pop($persons);

			// « la ferme d'Alexandre Exemple », « la ferme de Hugo Exemple, Jeanne Exemple et Pierre Exemple ».
			$farm = s("{farm}, la ferme {persons},", [
				'farm' => $farm,
				'persons' => \entry\IntentionUi::of(($persons === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $persons), 'last' => $last]), lower: FALSE)
			]);

		}

		return match($eProducer['status']) {
			Producer::ACTIVE => s("{farm} est déjà dans le réseau.", ['farm' => $farm]),
			Producer::INACTIVE => s("{farm} est parmi les anciennes fermes du réseau.", ['farm' => $farm])
		};

	}

	/**
	 * « Choisir » la ferme déjà dans le réseau : la lier à la personne d'où l'on vient, ou ouvrir sa fiche. Une ancienne
	 * ferme revient (`producer:doRestore`).
	 */
	protected function getChoose(Producer $eProducer, Person $ePerson): string {

		$label = s("Choisir {farm}", ['farm' => encode($eProducer['name'])]);

		if($eProducer['status'] === Producer::INACTIVE) {
			return '<a data-ajax="/network/producer:doRestore" post-id="'.$eProducer['id'].'"'.($ePerson->notEmpty() ? ' post-person="'.$ePerson['id'].'"' : '').' class="btn btn-primary">'.$label.'</a>';
		}

		if($ePerson->notEmpty()) {
			return '<a data-ajax="/network/producerPerson:doCreate" post-person="'.$ePerson['id'].'" post-producer="'.$eProducer['id'].'" class="btn btn-primary">'.$label.'</a>';
		}

		return '<a href="'.self::url($eProducer).'" class="btn btn-primary">'.$label.'</a>';

	}

	public function update(Producer $eProducer): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/network/producer:doUpdate', ['id' => 'network-producer-update', 'autocomplete' => 'off']);

			$h .= $form->hidden('id', $eProducer);

			$h .= $form->dynamicGroups($eProducer, ['name', 'postcode', 'country']);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-network-producer-update',
			title: s("Modifier une ferme"),
			body: $h
		);

	}

	/**
	 * Une ferme du réseau dans l'autocomplétion de « Ferme » : son nom, son code postal et ses personnes, chacun suivi
	 * du logo quand il est sur Ouvretaferme. Le texte repris dans le champ reste le nom nu.
	 */
	public static function getAutocomplete(Producer $eProducer): array {

		$more = [];

		if($eProducer['postcode'] !== NULL) {
			$more[] = encode($eProducer['postcode']);
		}

		if($eProducer['cPerson']->notEmpty()) {
			$more[] = implode(', ', $eProducer['cPerson']->makeArray(fn(Person $ePerson) => PersonUi::getNameWithLogo($ePerson)));
		}

		$item = '<div>';
			$item .= '<div>'.self::getNameEncoded($eProducer).'</div>';
			if($more !== []) {
				$item .= '<div class="util-annotation">'.implode(' · ', $more).'</div>';
			}
		$item .= '</div>';

		return [
			'value' => $eProducer['id'],
			'itemHtml' => $item,
			'itemText' => $eProducer['name']
		];

	}

	/**
	 * La dernière entrée de l'autocomplétion, forme de `\work\ToolUi::getProductCreateAutocomplete()`, « Créer une
	 * ferme » tant que rien n'est tapé : depuis la création d'une personne, elle ouvre « Nouvelle ferme » sous le champ ;
	 * depuis « Ajouter une ferme », dans un panneau (`network.js`). Les deux reçoivent le nom tapé.
	 */
	public static function getCreateAutocomplete(string $query): array {

		return [
			'class' => 'autocomplete-link',
			'value' => 'new',
			'itemHtml' => \Asset::icon('plus-circle').'<div>'.(($query === '') ? s("Créer une ferme") : s("Créer « {value} »", encode($query))).'</div>',
			'itemText' => $query
		];

	}

	/**
	 * Le champ « Ferme » d'une fiche : les premières fermes actives du réseau, le nombre des autres, puis la création. L'appelant dit le réseau
	 * (`autocompleteBody`) et le nom du champ que network.js écoute (`attributes`).
	 */
	public function query(\PropertyDescriber $d): void {

		$d->prepend = \Asset::icon('house-door');
		$d->field = 'autocomplete';
		$d->placeholder = s("Une ferme du réseau, ou une nouvelle");
		$d->autocompleteUrl = '/network/producer:query';
		$d->autocompleteResults = fn(Producer $e) => self::getAutocomplete($e);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Producer::model()->describer($property, [
			'name' => s("Nom"),
			'postcode' => s("Code postal"),
			'country' => s("Pays"),
		]);

		switch($property) {

			case 'country' :
				$d->values = fn() => \user\Country::form();
				$d->attributes = fn(\util\FormUi $form, Producer $e) => [
					'group' => is_array(\user\Country::form())
				];
				break;

		}

		return $d;

	}

}
?>
