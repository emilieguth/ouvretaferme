<?php
namespace amap;

/**
 * Les référents : sur la fiche d'un producteur, qui suit cette ferme pour le collectif, et sur la page
 * du bureau, ce que suit chaque personne et les producteurs que personne ne suit.
 *
 * Un geste par personne (direction A, arbitrée le 16/09) : un panneau à un champ pour désigner, la
 * roue de la ligne pour retirer. La page des référents désigne une personne chez plusieurs producteurs
 * d'un coup, par son propre panneau, et retire par la même roue.
 */
class ReferentUi {

	public function __construct() {
		\Asset::css('amap', 'referent.css');
	}

	public static function urlCreate(Producer $eProducer): string {
		return '/amap/referent:create?producer='.$eProducer['id'];
	}

	public static function urlCreateCollection(\structure\Structure $eStructure): string {
		return '/amap/referent:createCollection?amap='.$eStructure['id'];
	}

	/**
	 * Les référents d'un producteur, un rang chacun dans les informations de la fiche
	 * (`ProducerUi::getIdentity()`) : la personne, depuis quand elle le suit, et la roue qui la retire.
	 * Le geste de désignation est dans la roue de la tête de la fiche (`ProducerUi::getUpdate()`).
	 */
	public function getRecordItems(\Collection $cReferent): string {

		$h = '';

		foreach($cReferent as $eReferent) {

			$since = s("depuis le {date}", ['date' => \util\DateUi::numeric($eReferent['createdAt'], \util\DateUi::DATE)]);

			// Des span et non un div : au-delà de 768 px, la valeur d'une fiche dense met ses div en ligne, ce qui déferait la grille.
			$value = '<span class="amap-referent-person">';
				$value .= \main\DesignUi::getVignette('span', \user\UserUi::getVignette($eReferent['user'], '1.5rem'), '<span>'.self::getName($eReferent).' <span class="util-annotation">'.$since.'</span></span>');
			$value .= '</span>';

			$h .= \main\DesignUi::getRecordItem(s("Référent"), $value, $this->getLineActions($eReferent));

		}

		return $h;

	}

	/**
	 * Le nom mène à la fiche de l'adhérent quand le lecteur peut l'ouvrir. La liste du bureau
	 * (`ProducerUi::getReferents()`) et la page des référents nomment leurs référents de la même façon.
	 */
	public static function getName(Referent $eReferent): string {
		return self::getUserName($eReferent['user'], $eReferent['eCustomer']);
	}

	protected static function getUserName(\user\User $eUser, \selling\Customer $eCustomer): string {

		$name = $eUser->getName();

		if(self::assertCustomer($eCustomer) === FALSE) {
			return $name;
		}

		return '<a href="'.CustomerUi::url($eCustomer).'">'.$name.'</a>';

	}

	/**
	 * La fiche d'un adhérent s'ouvre sous quatre conditions (`page/customer.p.php:94` : la paire par
	 * défaut de `read()`, plus `addValidate: ['canManage', 'acceptAmap']`). Les poser ici, c'est ne
	 * proposer que ce que l'action accepte : cette table se rend aussi pour un référent, qui n'est
	 * pas du bureau et à qui le lien du nom serait refusé.
	 */
	protected static function assertCustomer(\selling\Customer $eCustomer): bool {

		return (
			$eCustomer->notEmpty() and
			$eCustomer->assertRead() and
			$eCustomer->canManage() and
			$eCustomer->acceptAmap()
		);

	}

	protected function getLineActions(Referent $eReferent): string {

		if($eReferent->assertDelete() === FALSE) {
			return '';
		}

		$items = '<a data-ajax="/amap/referent:doDelete" post-id="'.$eReferent['id'].'" class="dropdown-item" data-confirm="'.s("Retirer cette personne des référents de ce producteur ?").'" data-waiter>'.s("Retirer des référents").'</a>';

		return \main\DesignUi::getGear($items, $eReferent['user']->getName());

	}

	/**
	 * Le bouton de la tête désigne une personne chez n'importe quels producteurs, suivis ou non : la page
	 * sert le bureau qui répartit les producteurs entre les adhérents. Sans producteur actif, il n'y a
	 * personne à suivre, et l'écran vide invite le premier.
	 *
	 * Le titre est le nom du menu Producteurs, dont Référents est une page : la page ouverte se lit
	 * dans les onglets de tête, et un compte des référents à côté du nom du menu se lirait comme
	 * celui des producteurs.
	 */
	public function getPageTitle(\structure\Structure $eStructure, bool $create, int $level = 1, bool $help = FALSE): string {

		return \main\DesignUi::getPageHeader(
			s("Producteurs"),
			tools: HelpUi::getButton('referents', $help),
			create: $create ? \main\DesignUi::getCreateButton(self::urlCreateCollection($eStructure), s("Ajouter un référent"), 'person-plus-fill') : '',
			level: $level
		);

	}

	/**
	 * Le bloc « Référents » sous la liste du bureau, sur les comptes de `ReferentLib::countByAmap()`. Les producteurs
	 * sans référent mènent à leur bloc sur la page « Référents », qui ne le pose que s'il y en a : à zéro, le chiffre
	 * n'a nulle part où mener.
	 */
	public function getBureau(\structure\Structure $eStructure, array $referents): string {

		$url = \structure\StructureUi::urlAmapReferents($eStructure);

		$h = \main\DesignUi::getTitle('h3', s("Référents").' '.\main\DesignUi::getCounter($referents['referents']), '<a href="'.$url.'" class="btn btn-outline-primary">'.s("Voir les référents").'</a>', 'mt-2');

		$h .= \main\DesignUi::getFiguresLine([
			\main\DesignUi::getFiguresLineItem((string)$referents['followed'], p("producteur suivi", "producteurs suivis", $referents['followed'])),
			($referents['orphans'] > 0) ?
				\main\DesignUi::getFiguresLineItem((string)$referents['orphans'], s("sans référent"), $url.'#amap-referents-orphans', 'todo') :
				\main\DesignUi::getFiguresLineItem((string)$referents['orphans'], s("sans référent"))
		], layout: 'card');

		return $h;

	}

	public function getPage(\structure\Structure $eStructure, \Collection $cProducer, \Collection $cUserReferent, \Collection $cProducerOrphan, \structure\Role $eRoleProducer): string {

		if($cProducer->empty()) {
			return $this->getPageEmpty($eStructure, $eRoleProducer);
		}

		// Les producteurs que personne ne suit d'abord : ce sont eux qui attendent un geste du bureau.
		$h = '';

		if($cProducerOrphan->notEmpty()) {
			$h .= $this->getPageOrphans($cProducerOrphan);
		}

		if($cUserReferent->notEmpty()) {
			$h .= $this->getPageReferents($cUserReferent, $cProducerOrphan->notEmpty());
		}

		return $h;

	}

	protected function getPageEmpty(\structure\Structure $eStructure, \structure\Role $eRoleProducer): string {

		// Pas « ne livre encore » : un producteur retiré peut livrer ses souscriptions en cours, sans
		// plus recevoir de référent, et l'AMAP en a peut-être déjà eu.
		return \main\DesignUi::getBlockEmpty(
			s("Aucun producteur à suivre"),
			s("Chaque producteur reçoit ses référents parmi les adhérents qui ont un compte."),
			'<a href="'.ProducerUi::urlInvite($eStructure, $eRoleProducer, 'referent').'" class="btn btn-primary">'.s("Inviter un producteur").'</a>',
			cta: TRUE
		);

	}

	protected function getPageReferents(\Collection $cUserReferent, bool $withOrphans): string {

		$h = \main\DesignUi::getTitle('h3', s("Référents").' '.\main\DesignUi::getCounter($cUserReferent->count()), class: $withOrphans ? 'mt-2' : '');

		$h .= '<div class="util-table util-table-even util-table-stack util-list-cards amap-referents mb-2">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Référent").'</div>';
				$h .= '<div>'.s("Producteurs").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cUserReferent as $eUser) {

				$h .= '<div class="util-table-row">';
					$h .= '<div class="util-list-subject"><b>'.self::getUserName($eUser, $eUser['eCustomer']).'</b></div>';
					$h .= '<div class="util-vignettes">';
						// L'identifiant est ce qu'éclaire le panneau à plusieurs producteurs après l'ajout.
						foreach($eUser['cReferent'] as $eReferent) {
							$h .= ProducerUi::getSheetVignette($eReferent['producer'], attributes: ['id' => 'amap-referent-'.$eReferent['id']]);
						}
					$h .= '</div>';
					$h .= '<div class="text-end util-table-stack-action">'.$this->getUserActions($eUser).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La roue d'une personne retire chacune de ses désignations, par l'action de la fiche : le titre du
	 * menu nomme la personne, l'intertitre dit le geste une fois, chaque entrée nomme le producteur.
	 * À partir de deux, une dernière entrée les retire toutes d'un coup.
	 */
	protected function getUserActions(\user\User $eUser): string {

		$cReferentDelete = $eUser['cReferent']->find(fn(Referent $eReferent) => $eReferent->assertDelete());

		if($cReferentDelete->empty()) {
			return '';
		}

		$items = '<div class="dropdown-subtitle">'.s("Retirer de").'</div>';

		foreach($cReferentDelete as $eReferent) {

			$producer = encode($eReferent['producer']['producer']['name']);

			$items .= '<a data-ajax="/amap/referent:doDelete" post-id="'.$eReferent['id'].'" class="dropdown-item" data-confirm="'.s("Retirer {user} des référents de {producer} ?", ['user' => $eUser->getName(), 'producer' => $producer]).'" data-waiter>'.$producer.'</a>';

		}

		if($cReferentDelete->count() > 1) {

			// Un lien porte la collection sans formulaire : un attribut ne se répète pas, donc chaque
			// identifiant prend son rang, et lime.js poste ids[0], ids[1]… que POST('ids', 'array') relit.
			$ids = '';

			foreach(array_values($cReferentDelete->getIds()) as $position => $id) {
				$ids .= ' post-ids['.$position.']="'.$id.'"';
			}

			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<a data-ajax="/amap/referent:doDeleteCollection"'.$ids.' class="dropdown-item" data-confirm="'.s("Retirer {user} des référents de ses {value} producteurs ?", ['user' => $eUser->getName(), 'value' => $cReferentDelete->count()]).'" data-waiter>'.s("Tous ses producteurs").'</a>';

		}

		return \main\DesignUi::getGear($items, $eUser->getName());

	}

	/**
	 * Chaque rang attend un référent, d'où la teinte d'un rang à faire. L'identifiant du bloc est
	 * l'ancre où mène le compte des producteurs sans référent.
	 */
	protected function getPageOrphans(\Collection $cProducerOrphan): string {

		$h = '<div id="amap-referents-orphans">';

			$h .= \main\DesignUi::getTitle('h3', s("Producteurs sans référent").' '.\main\DesignUi::getCounter($cProducerOrphan->count()));

			$h .= '<div class="util-table util-table-even util-table-stack util-list-cards amap-referents-orphans">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Producteur").'</div>';
					$h .= '<div>'.s("Contrat").'</div>';
				$h .= '</div>';

				foreach($cProducerOrphan as $eProducer) {

					$h .= '<div class="util-table-row util-table-row-state util-deck-accent-todo">';
						$h .= '<div class="util-list-subject">'.ProducerUi::getSheetVignette($eProducer, TRUE).'</div>';
						$h .= '<div data-label="'.s("Contrat").'">';
							foreach($eProducer['cContractUnfinished'] as $eContract) {
								$h .= '<div>'.encode($eContract['name']).'</div>';
							}
						$h .= '</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function create(Referent $eReferent): \Panel {

		$eProducer = $eReferent['producer'];

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/referent:doCreate');

			$h .= $form->hidden('producer', $eProducer);
			$h .= $form->dynamicGroup($eReferent, 'user*');

			$h .= $form->group(
				content: $form->submit(s("Choisir"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-referent-create',
			title: s("Ajouter un référent"),
			subTitle: encode($eProducer['producer']['name']),
			body: $h
		);

	}

	/**
	 * Une personne chez plusieurs producteurs : tous ceux de l'AMAP en cases, suivis ou non, chacun avec ses
	 * référents. La personne choisie, `AmapReferent.refresh()` (`static/js/referent.js`) marque les producteurs
	 * qu'elle suit déjà et la retire de leurs autres référents, nomme ceux des producteurs pris qui laissent leurs
	 * référents modifier les produits, et compte sur le bouton les producteurs qu'il prend. Tout est rendu ici,
	 * le script ne fait que montrer, cacher et compter.
	 *
	 * Le panneau porte l'identifiant de celui d'un seul producteur : les deux ne s'ouvrent jamais ensemble.
	 */
	public function createCollection(\structure\Structure $eStructure, \Collection $cProducer): \Panel {

		\Asset::js('amap', 'referent.js');

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/referent:doCreateCollection', ['id' => 'amap-referent-collection']);

			$h .= $form->hidden('amap', $eStructure);

			// La complétion lit l'AMAP et non un producteur, que le describer attend (`p()`).
			$h .= $form->dynamicGroup(new Referent(), 'user*', function(\PropertyDescriber $d) use($eStructure) {
				$d->autocompleteUrl = '/amap/referent:queryCollection';
				$d->autocompleteBody = ['amap' => $eStructure['id']];
			});

			$compose = '<div class="form-info hide" id="amap-referent-compose" data-and="'.encode(s("{list} et {last}", ['list' => '{list}', 'last' => '{last}'])).'">';
				$compose .= s("Chez {value}, le référent modifie aussi les produits des contrats.", ['value' => '<span></span>']);
			$compose .= '</div>';

			// Une case par producteur, chacune portant ce que le script lit. La liste est lue par la page et
			// n'est la valeur d'aucune propriété : rien n'y est à vider ni à recocher.
			$producers = $form->checkboxes('producers[]', $cProducer, attributes: [
				'all' => FALSE,
				'callbackCheckboxContent' => fn(Producer $eProducer) => $this->getCollectionContent($eProducer),
				'callbackCheckboxAttributes' => fn(Producer $eProducer) => $this->getCollectionAttributes($eProducer)
			]);

			$h .= $form->group(s("Producteurs"), $producers.$compose, ['data-wrapper' => 'producers']);

			$h .= $form->group(
				content: $form->submit(s("Ajouter"), [
					'disabled' => 'disabled',
					'data-label-singular' => s("Ajouter"),
					'data-label-plural' => s("Ajouter à {value} producteurs", ['value' => '{value}'])
				])
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-referent-create',
			title: s("Ajouter un référent"),
			body: $h
		);

	}

	/**
	 * Le libellé de la case d'un producteur : sa vignette, sans lien puisqu'elle est dans le libellé de la case,
	 * le badge des producteurs que la personne choisie suit, puis ses autres référents. Les virgules entre eux
	 * sont dans la feuille, pour qu'un nom caché n'en laisse pas une de trop.
	 */
	protected function getCollectionContent(Producer $eProducer): string {

		$h = '<div class="util-vignettes">';
			$h .= ProducerUi::getVignette($eProducer['producer']);
			$h .= '<span class="badge badge-neutral hide">'.\Asset::icon('check-lg').' '.s("Déjà référent").'</span>';
			if($eProducer['cReferent']->notEmpty()) {
				$h .= '<span class="util-annotation amap-referent-others">';
					foreach($eProducer['cReferent'] as $eReferent) {
						$h .= '<span data-user="'.$eReferent['user']['id'].'">'.$eReferent['user']->getName().'</span>';
					}
				$h .= '</span>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que la case dit au script : qui suit déjà le producteur, et son nom s'il laisse l'AMAP gérer ses
	 * contrats en son nom, ses référents les composant alors.
	 */
	protected function getCollectionAttributes(Producer $eProducer): array {

		$attributes = [
			'data-referents' => implode(' ', $eProducer['cReferent']->getColumnCollection('user')->getIds())
		];

		if($eProducer['manage'] === Producer::GRANTED) {
			$attributes['data-compose'] = $eProducer['producer']['name'];
		}

		return $attributes;

	}

	/**
	 * Les lignes de la complétion des deux panneaux. La ligne d'invitation suit celle de l'adhérent qu'elle
	 * concerne : séparées, on ne saurait plus qui inviter.
	 */
	public static function getAutocompleteResults(\Collection $cCustomer): array {

		$results = [];

		foreach($cCustomer as $eCustomer) {

			$results[] = self::getAutocompleteCustomer($eCustomer);

			$invite = self::getAutocompleteInvite($eCustomer);

			if($invite !== NULL) {
				$results[] = $invite;
			}

		}

		return $results;

	}

	/**
	 * Une ligne d'adhérent : son nom, suivi du disque de Ouvretaferme quand un compte est rattaché, comme
	 * sur la liste des adhérents, et dessous son adresse, son absence, ou l'invitation en cours.
	 *
	 * Qui n'a pas de compte reste dans la liste, sans disque et sans pouvoir être choisi : le bureau voit
	 * que la personne existe, et la ligne d'invitation qui la suit dit le geste qui manque, au lieu de
	 * la chercher en vain.
	 */
	public static function getAutocompleteCustomer(\selling\Customer $eCustomer): array {

		if($eCustomer['user']->notEmpty()) {

			return [
				'value' => $eCustomer['user']['id'],
				'itemHtml' => self::getAutocompleteItem(CustomerUi::getNameWithLogo($eCustomer), encode($eCustomer['user']['email'])),
				'itemText' => $eCustomer->getName()
			];

		}

		return [
			'type' => 'disabled',
			'itemHtml' => self::getAutocompleteItem(encode($eCustomer->getName()), self::getReason($eCustomer))
		];

	}

	/**
	 * La ligne d'invitation, sous celle de l'adhérent qu'elle concerne : le bureau ouvre le geste qui
	 * manque sans quitter le panneau.
	 */
	public static function getAutocompleteInvite(\selling\Customer $eCustomer): ?array {

		if(CustomerUi::isInvitable($eCustomer)) {
			$label = s("Inviter {value} à créer un compte", encode($eCustomer['firstName'] ?? $eCustomer['lastName']));
		} else if(CustomerUi::isResendable($eCustomer)) {
			$label = s("Renvoyer l'invitation à {value}", encode($eCustomer['firstName'] ?? $eCustomer['lastName']));
		} else {
			return NULL;
		}

		return [
			'type' => 'link',
			'link' => CustomerUi::urlInvite($eCustomer),
			'itemHtml' => \Asset::icon('envelope').'<div>'.$label.'</div>'
		];

	}

	protected static function getAutocompleteItem(string $name, string $detail): string {
		return '<div>'.$name.'<br/><small class="color-muted">'.$detail.'</small></div>';
	}

	protected static function getReason(\selling\Customer $eCustomer): string {

		if($eCustomer['email'] === NULL) {
			return s("Sans adresse e-mail");
		}

		if(CustomerUi::isResendable($eCustomer)) {
			return s("Invitation envoyée, valable jusqu'au {date}", ['date' => \util\DateUi::numeric($eCustomer['invite']['expiresAt'], \util\DateUi::DATE)]);
		}

		return encode($eCustomer['email']);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Referent::model()->describer($property, [
			'user' => s("Adhérent")
		]);

		switch($property) {

			case 'user' :

				$d->prepend = \Asset::icon('person-bounding-box');
				$d->field = 'autocomplete';
				$d->placeholder = s("Tapez un nom");

				$d->autocompleteUrl = '/amap/referent:query';
				$d->autocompleteBody = fn(\util\FormUi $form, Referent $e) => ['producer' => $e['producer']['id']];
				$d->wrapper = 'user';

				break;

		}

		return $d;

	}

}
?>
