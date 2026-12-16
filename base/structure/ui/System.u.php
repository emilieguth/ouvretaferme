<?php
namespace structure;

class SystemUi {

	public function __construct() {

		\Asset::css('structure', 'system.css');
		\Asset::js('structure', 'system.js');

	}

	private const SELLING = [
		'sellingDirect' => 'direct',
		'sellingSemi' => 'semi',
		'sellingLong' => 'long',
	];

	/**
	 * `$inviteKey`, la clé de l'invitation d'AMAP qui a fait créer la structure : les ateliers la
	 * transmettent à la page d'arrivée (`StructureUi::urlStart()`). `$aidQuery`, la sélection d'aides d'où
	 * vient la personne, que les ateliers transmettent à l'outil (`AidUi::urlSelection()`).
	 */
	public static function urlUpdateProductions(System $eSystem, ?string $inviteKey = NULL, ?string $aidQuery = NULL): string {
		return '/structure/system:updateProductions?id='.$eSystem['id'].(($inviteKey !== NULL) ? '&inviteKey='.urlencode($inviteKey) : '').(($aidQuery !== NULL) ? '&aidQuery='.urlencode($aidQuery) : '');
	}

	/**
	 * Les écrans de la communauté qui mènent à celui des productions ou du lieu de production, et où l'enregistrement
	 * ramène (`urlOrigin()`). Un jeton, jamais une adresse : un autre retour serait une redirection ouverte.
	 */
	const ORIGINS = ['instantanes', 'alertes', 'producteurs', 'fiche'];

	public static function urlUpdate(System $eSystem, ?string $origin = NULL): string {
		return '/structure/system:update?id='.$eSystem['id'].(($origin !== NULL) ? '&origin='.urlencode($origin) : '');
	}

	public static function urlUpdatePlace(System $eSystem, ?string $origin = NULL): string {
		return '/structure/system:updatePlace?id='.$eSystem['id'].(($origin !== NULL) ? '&origin='.urlencode($origin) : '');
	}

	/**
	 * L'écran de la communauté où l'enregistrement ramène la ferme : le mur, panneau « Poster un instantané » ouvert, la
	 * carte des alertes, panneau Signaler ouvert, la carte des producteurs sur sa mini-fiche, ou sa fiche. NULL hors des
	 * jetons.
	 */
	public static function urlOrigin(System $eSystem, ?string $origin): ?string {

		$eStructure = $eSystem['structure'];

		return match($origin) {
			'instantanes' => \main\ForumUi::url('showcasePost', $eStructure),
			'alertes' => \main\ForumUi::url('mapSighting', $eStructure),
			'producteurs' => \main\ForumUi::url('mapProducers', $eStructure),
			'fiche' => \main\ForumUi::url('farm', $eStructure),
			default => NULL
		};

	}

	/**
	 * La flèche de retour de l'écran des productions : l'écran de la communauté d'où vient la ferme, sans panneau, puisqu'elle
	 * renonce. Les réglages de production de la ferme hors des jetons, et sans la communauté.
	 */
	public static function urlBack(System $eSystem, ?string $origin): string {

		$eStructure = $eSystem['structure'];

		$url = match($origin) {
			'instantanes' => \main\ForumUi::url('showcases'),
			'alertes' => \main\ForumUi::url('mapSightings'),
			'producteurs' => \main\ForumUi::url('mapProducers', $eStructure),
			'fiche' => \main\ForumUi::url('farm', $eStructure),
			default => NULL
		};

		return $url ?? StructureUi::urlSettingsProduction($eStructure);

	}

	public function getStart(System $eSystem) {

		$start = '<p>';
			$start .= s("Renseignez les ateliers de votre ferme pour mieux profiter des fonctionnalités à venir sur {siteName} !");
		$start .= '</p>';

		return \main\DesignUi::getStartPoster(
			title: s("Les ateliers"),
			word: s("ateliers"),
			content: $start,
			buttons: '<a href="/structure/system:update?id='.$eSystem['id'].'" class="btn btn-xl btn-outline-primary">'.s("Démarrer").'</a>',
			friend: 'libellule',
			friendAbove: TRUE
		);

	}

	public function display(Structure $eStructure, System $eSystem, \Collection $cProduction): string {

		if(
			FEATURE_SYSTEM_PROMO and
			$cProduction->empty()
		) {
			return $this->getStart($eSystem);
		}

		$h = '<div class="util-block">';

			if($cProduction->notEmpty()) {

				$h .= \main\DesignUi::getTitle(
					'h4',
					($cProduction->count() > 1) ? p("Atelier", "Ateliers", $cProduction->count()) : s("Atelier"),
					'<a href="/structure/system:update?id='.$eSystem['id'].'" class="btn btn-outline-primary">'.\Asset::icon('gear-fill').' '.s("Modifier").'</a>'
				);


				$h .= '<dl class="system-productions">';

					foreach($cProduction as $eProduction) {

						$h .= '<dt>';
							$h .= ProductionUi::get($eProduction['fqn']);
						$h .= '</dt>';

						$h .= '<dd>';
							$h .= new ProductionUi()->getDetails($eProduction, $eStructure);
						$h .= '</dd>';

					}

				$h .= '</dl>';

			}
			
			$list = '';

			if($eSystem['place'] !== NULL) {
				$list .= '<dt>'.s("Lieu de production").'</dt>';
				$list .= '<dd>';
					$list .= encode($eSystem['place']);
					if($eSystem['placeDepartment'] !== NULL) {
						$list .= '<div class="util-presentation-detail font-sm">'.\main\FranceUi::getDepartmentName($eSystem['placeDepartment']).' ('.$eSystem['placeDepartment'].')</div>';
					}
				$list .= '</dd>';
			}

			if($eSystem['altitude']) {
				$list .= '<dt>'.s("Altitude").'</dt>';
				$list .= '<dd>'.s("{value} m", encode($eSystem['altitude'])).'</dd>';
			}

			if($eSystem['totalArea']) {
				$list .= '<dt>'.s("Surface agricole utile").'</dt>';
				$list .= '<dd>'.s("{value} ha", encode($eSystem['totalArea'])).'</dd>';
			}

			if($eSystem['climate']) {
				$list .= '<dt>'.s("Climat").'</dt>';
				$list .= '<dd>'.self::p('climate')->values[$eSystem['climate']].'</dd>';
			}

			if($eSystem['soil'] or $eSystem['ph']) {

				$list .= '<dt>'.s("Sol").'</dt>';
				$list .= '<dd>';

					$values = [];

					if($eSystem['soil']) {
						$values[] = self::p('soil')->values[$eSystem['soil']];
					}

					if($eSystem['ph']) {
						$values[] = s("pH {value}", $eSystem['ph']);
					}

					$list .= implode(' &middot; ', $values);

				$list .= '</dd>';

			}

			if($eSystem['sellingDirect'] or $eSystem['sellingSemi'] or $eSystem['sellingLong']) {

				$list .= '<dt>'.s("Commercialisation").'</dt>';
				$list .= '<dd>';

					$values = [];

					foreach(array_keys(self::SELLING) as $property) {

						if($eSystem[$property]) {
							$values[] = \main\DesignUi::getSplitBadge(self::p($property)->label, \util\TextUi::pc($eSystem[$property]), 'settings');
						}

					}

					$list .= implode(' &middot; ', $values);

				$list .= '</dd>';

			}

			if($eSystem['hrFarmer'] or $eSystem['hrEmployee'] or $eSystem['hrOther']) {

				$list .= '<dt>'.s("Main d'oeuvre").'</dt>';
				$list .= '<dd>';

					$values = [];

					if($eSystem['hrFarmer']) {
						$values[] = \main\DesignUi::getSplitBadge(s("Exploitant"), $eSystem['hrFarmer'], 'settings').'</span>';
					}

					if($eSystem['hrEmployee']) {
						$values[] = \main\DesignUi::getSplitBadge(s("Salarié"), $eSystem['hrEmployee'], 'settings').'</span>';
					}

					if($eSystem['hrOther']) {
						$values[] = \main\DesignUi::getSplitBadge(s("Stagiaire / Bénévole"), $eSystem['hrOther'], 'settings').'</span>';
					}

					$list .= implode(' &middot; ', $values);

				$list .= '</dd>';

			}

			if($list) {

				$h .= '<hr/>';

				$h .= '<h4>';
					$h .= s("Système");
				$h .= '</h4>';
				$h .= '<dl class="util-presentation util-presentation-2">';
					$h .= $list;
				$h .= '</dl>';

			}

		$h .= '</div>';


		return $h;

	}

	/**
	 * Les ateliers, troisième étape de la création d'une structure, sur une page à elle comme « Par quoi
	 * démarrer » qui la suit : la création y mène depuis l'accueil comme depuis un panneau.
	 * Planche « dashboard-169-arrivee-v3 » (piste « Une question à la fois », validée le 14/11/2026).
	 */
	public function updateProductions(System $eSystem): string {

		\Asset::css('main', 'onboarding.css');

		$eStructure = $eSystem['structure'];

		$form = new \util\FormUi();

		$h = '<div class="onboarding">';

			$h .= '<div class="onboarding-panel onboarding-panel-plain onboarding-panel-question onboarding-narrow">';
				$h .= '<div class="onboarding-steps">';

					$h .= StructureProducerUi::getCreateProgress($eSystem['aidQuery'], 3);

					$h .= $form->openAjax('/structure/system:doUpdateProductions', ['class' => 'onboarding-step is-current']);

						$h .= $form->hidden('id', $eSystem);

						if($eSystem['inviteKey'] !== NULL) {
							$h .= $form->hidden('inviteKey', $eSystem['inviteKey']);
						}

						if($eSystem['aidQuery'] !== NULL) {
							$h .= $form->hidden('aidQuery', $eSystem['aidQuery']);
						}

						$title = '<div>'.encode($eStructure['name']).'</div>';
						$title .= '<h2>'.s("Que produisez-vous ?").'</h2>';

						$h .= \main\DesignUi::getVignette('div', StructureUi::getLogo($eStructure, '4rem'), '<div>'.$title.'</div>');

						$h .= new ProductionUi()->chooseDomains($form, $eStructure, $eSystem['cProduction'], $eSystem['productionsOpen'], $eSystem['propertiesProduction']);

						// Venue de l'outil des aides, la création y retourne : sa barre s'arrête ici.
						$h .= '<div class="onboarding-footer">';
							$h .= '<div class="onboarding-footer-main">'.$form->submit(($eSystem['aidQuery'] === NULL) ? s("Continuer") : s("Terminer"), ['class' => 'btn btn-primary']).'</div>';
						$h .= '</div>';

					$h .= $form->close();

				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function update(System $eSystem, ?string $origin = NULL): string {
		return $this->getUpdateForm($eSystem, '/structure/system:doUpdate', s("Enregistrer"), workforce: TRUE, origin: $origin);
	}

	/**
	 * Le même formulaire, posé dans le panneau de partage d'une ferme à un groupe.
	 *
	 * Sans la main d'oeuvre : le temps de travail ne s'affiche jamais sur la fiche publique,
	 * et un écran de consentement ne réclame pas ce qu'il s'engage à ne pas montrer.
	 */
	public function updateShare(System $eSystem, string $skip): string {
		return $this->getUpdateForm($eSystem, '/structure/system:doUpdateShare', s("Enregistrer et continuer"), workforce: FALSE, skip: $skip);
	}

	protected function getUpdateForm(System $eSystem, string $action, string $submit, bool $workforce, string $skip = '', ?string $origin = NULL): string {

		$form = new \util\FormUi();

		$h = $form->openAjax($action, ['class' => 'system-update-form']);

			$h .= $form->hidden('id', $eSystem);

			if($origin !== NULL) {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $form->group(
				content: '<h3>'.s("Ateliers").'</h3>'
			);

			$h .= new ProductionUi()->choose($form, $eSystem['structure'], $eSystem['cProduction']);

			$h .= '<br/>';

			$h .= $form->group(
				content: '<h3>'.s("Système de production").'</h3>'
			);

			$h .= $form->dynamicGroups($eSystem, ['place', 'placeLngLat']);

			// L'altitude se déduit des coordonnées et ne se saisit pas : sans lieu il n'y a rien à
			// montrer. Le climat, lui, ne dépend ni du lieu connu ni du métier exercé.
			$h .= '<div class="place-located'.($eSystem['placeLngLat'] ? '' : ' hide').'">';
				$h .= $form->dynamicGroups($eSystem, ['altitude']);
			$h .= '</div>';

			$h .= $form->dynamicGroups($eSystem, ['climate']);

			$h .= '<div data-for-global="'.implode(' ', Production::getOptions('systemFarming')).'">';
				$h .= $form->group(
					s("Informations sur le système"),
					$form->dynamicFieldsets($eSystem, ['totalArea', 'soil', 'ph'])

				);
			$h .= '</div>';

			// La pastille de couleur n'est ajoutée qu'ici : elle relie le champ à son segment de
			// la barre de répartition, qui n'existe que dans ce formulaire.
			$sellingLegends = [];

			foreach(array_keys(self::SELLING) as $property) {
				$sellingLegends[$property] = fn(\PropertyDescriber $d) => $d->label = self::getSellingLegend($property);
			}

			$h .= $form->group(
				s("Commercialisation"),
				$form->dynamicFieldsets($eSystem, array_keys(self::SELLING), $sellingLegends).
				$this->getSellingRepartition($eSystem)
			);

			if($workforce) {
				$h .= $form->group(
					s("Main d'oeuvre disponible"),
					$form->dynamicFieldsets($eSystem, ['hrFarmer', 'hrEmployee', 'hrOther'])

				);
			}

			if($skip === '') {

				$h .= $form->group(
					content: $form->submit($submit)
				);

			} else {

				$h .= '<div class="onboarding-footer">';
					$h .= '<div class="onboarding-footer-side">'.$skip.'</div>';
					$h .= '<div class="onboarding-footer-main">'.$form->submit($submit, ['class' => 'btn btn-primary']).'</div>';
				$h .= '</div>';

			}

		$h .= $form->close();

		return $h;

	}

	/**
	 * Barre de répartition des ventes, ajustable à la souris et synchronisée avec les trois champs
	 */
	public function getSellingRepartition(System $eSystem): string {

		$values = [];

		foreach(self::SELLING as $property => $mode) {
			$values[$mode] = (int)$eSystem[$property];
		}

		$unset = (array_sum($values) === 0);

		$h = '<div class="system-selling '.($unset ? 'system-selling-unset' : '').'" onrender="StructureSystem.init(this)">';

			$h .= '<div class="system-selling-bar">';

				$h .= '<div class="system-selling-parts">';

					$offset = 0;

					foreach($values as $mode => $value) {
						$h .= '<div class="system-selling-part system-selling-'.$mode.'" data-selling="'.$mode.'" style="left: '.$offset.'%; width: '.$value.'%">'.($value >= 10 ? $value.'&nbsp;%' : '').'</div>';
						$offset += $value;
					}

				$h .= '</div>';

				$h .= '<div class="system-selling-handle" data-selling-handle="0" style="left: '.$values['direct'].'%"></div>';
				$h .= '<div class="system-selling-handle" data-selling-handle="1" style="left: '.($values['direct'] + $values['semi']).'%"></div>';

			$h .= '</div>';

			$h .= '<div class="system-selling-footer">';

				$h .= '<a class="system-selling-reset" data-action="selling-reset">'.s("Effacer la répartition").'</a>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function updatePlace(System $eSystem, ?string $origin = NULL): \Panel {

		$eSystem->expects([
			'structure' => ['legalCountry']
		]);

		$eStructure = $eSystem['structure'];

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/system:doUpdatePlace');

			$h .= $form->hidden('id', $eSystem);

			if($origin !== NULL) {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $form->group(
				s("Pays"),
				content: '<b>'.\user\Country::ask($eStructure['legalCountry'])['name'].'</b>'
			);
			$h .= $form->dynamicGroups($eSystem, ['place', 'placeLngLat']);

			$h .= '<div class="place-located '.($eSystem['placeLngLat'] ? '' : 'hide').'">';
				$h .= $form->dynamicGroup($eSystem, 'altitude');
			$h .= '</div>';

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-structure-place',
			title: s("Lieu de production"),
			body: $h
		);

	}

	/**
	 * Le point de couleur relie le champ à son segment dans la barre de répartition.
	 *
	 * Posé sur le libellé du champ au moment de le rendre, et non dans le describer : celui-ci
	 * est la source du libellé pour tout le monde, y compris la fiche de lecture, où une
	 * pastille aux couleurs de la barre n'aurait rien à faire.
	 */
	private static function getSellingLegend(string $property): string {

		return '<span class="system-selling-dot system-selling-'.self::SELLING[$property].'"></span>'.self::p($property)->label;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = System::model()->describer($property, [
			'place' => s("Lieu de production"),
			'totalArea' => s("Surface agricole utile <i>(SAU)</i>"),
			'altitude' => s("Altitude de la production"),
			'climate' => s("Contexte climatique"),
			'soil' => s("Texture du sol"),
			'ph' => s("pH"),
			'hrFarmer' => s("Exploitant"),
			'hrEmployee' => s("Salarié"),
			'hrOther' => s("Stagiaire / Bénévole"),
			'sellingDirect' => s("Vente directe"),
			'sellingSemi' => s("Vente demi-gros"),
			'sellingLong' => s("Circuits longs"),
		]);

		switch($property) {

			case 'place' :
				$d->autocompleteBody = function(\util\FormUi $form, System $e) {
					return [
						'structure' => $e['structure']['id']
					];
				};
				new \main\PlaceUi()->query($d, draggable: TRUE);
				break;

			case 'placeLngLat' :
				$d->field = NULL;
				break;

			case 'totalArea' :
				$d->unit = s("ha");
				break;

			case 'altitude' :
				$d->unit = s("m");
				break;

			case 'hrFarmer' :
			case 'hrEmployee' :
			case 'hrOther' :
				$d->append = '<div class="text-start font-xs" style="line-height: 1">'.s("temps<br/>plein").'</div>';
				break;

			case 'sellingDirect' :
			case 'sellingSemi' :
			case 'sellingLong' :
				$d->unit = s("%");
				break;

			case 'climate' :
				$d->field = 'select';
				$d->values = [
					System::OCEANIC => s("Océanique"),
					System::CONTINENTAL => s("Continental"),
					System::MEDITERRANEAN => s("Méditerranéen"),
					System::MOUNTAIN => s("Montagnard"),
				];
				break;

			case 'soil' :
				$d->field = 'select';
				$d->values = [
					System::SABLEUX => 'Sable',
					System::LIMONEUX => 'Limon',
					System::ARGILEUX => 'Argile',
					['label' => s("Autres textures"), 'attributes' => ['disabled']],
					System::SABLO_LIMONEUX => 'Sable limoneux',
					System::LIMONO_SABLEUX => 'Limon sableux',
					System::SABLO_ARGILEUX => 'Sable argileux',
					System::SABLO_ARGILO_LIMONEUX => 'Sable argilo-limoneux',
					System::ARGILO_SABLEUX => 'Argile sableuse',
					System::LIMONO_ARGILEUX => 'Limon argileux',
					System::LIMONO_ARGILO_SABLEUX => 'Limon argilo-sableux',
					System::ARGILO_LIMONEUX => 'Argile limoneuse',
				];
				break;

		}

		return $d;

	}

}
