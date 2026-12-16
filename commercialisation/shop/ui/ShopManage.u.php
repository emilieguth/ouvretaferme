<?php
namespace shop;

class ShopManageUi {

	public function __construct() {

		\Asset::css('shop', 'shop.css');
		\Asset::css('shop', 'manage.css');

	}
	
	public function getIntroCreate(Shop $eShop): string {

		$eStructure = $eShop['structure'];

		if($eStructure->isVerifiedCountry() === FALSE) {
			return new \structure\StructureUi()->getLegalForm($eStructure, onlyCountry: TRUE);
		}

		if($eStructure->isVatAccountingConfigured() === FALSE) {

			$h = '<h3>'.s("Informations requises par rapport à la TVA pour votre structure").'</h3>';
			$h .= new \structure\ConfigurationUi()->updateVat($eStructure, new \Collection());

			return $h;

		}

		if($eShop->assertCreate() === FALSE) {
			return '';
		}

		return new StartUi()->get($eShop);

	}

	public function getList(\structure\Structure $eStructure, \Collection $cShop): string {

		$uiDate = new DateUi();

		$h = '<div class="util-cards util-cards-2 mb-2">';

			foreach($cShop as $eShop) {

				$eDate = $eShop['date'];

				$hasDate = (
					$eShop->isClosedToCustomers() === FALSE and
					$eDate->notEmpty()
				);

				$accent = match($hasDate ? $uiDate->getStatusAccent($eShop, $eDate) : '') {
					'order' => 'util-deck-accent-order',
					'success' => 'util-deck-accent-success',
					'info' => 'util-deck-accent-info',
					'' => '',
				};

				$title = encode($eShop['name']);

				if($eShop['shared']) {
					$title .= '<span class="badge badge-info">'.ShopUi::getSharedLabel($eShop).'</span>';
				}

				$figures = '';

				if($hasDate) {

					$figures .= '<div class="util-deck-figures">';

						// La date manque sur une vente en continu, ses ventes sont comptées
						// comme les autres : seule la date sort de la ligne, pas ce qu'elle
						// a vendu.
						if($eDate['deliveryDate'] !== NULL) {
							$figures .= \util\DateUi::calendar($eDate['deliveryDate']);
						}

						$figures .= \main\DesignUi::getDeckFigure(s("Ventes"), (string)$eDate['sales']['countValid']);

						// Un montant ne s'écrit pas à côté de « 0 vente » : la ligne l'a déjà dit.
						//
						// ⚠️ La condition porte sur le compte et non sur le montant lui-même :
						// une date sans aucune vente ne vient pas de l'agrégat mais du défaut de
						// `delegateArray()` (`DateLib::getMostRelevantByShops()`), qui ne porte
						// pas les clés de montant. Les lire d'abord lève une notice, et une
						// notice casse le JSON de toute réponse ajax de la page.
						if($eDate['sales']['countValid'] > 0) {
							$figures .= \main\DesignUi::getDeckFigure(s("Montant"), \util\TextUi::money($eDate['sales']['amountValidIncludingVat']));
						}

					$figures .= '</div>';

				}

				$h .= '<a href="'.ShopUi::adminUrl($eStructure, $eShop).'" class="util-deck '.$accent.'">';

					$h .= \main\DesignUi::getDeckHeadVisual($this->getListLogo($eShop), $title, '', 'chevron-right', more: $figures);

					$h .= '<div class="util-deck-band util-deck-band-state">';
						if($hasDate) {
							$h .= $uiDate->getStatus($eShop, $eDate, withColor: FALSE);
						} else if($eShop->isClosedToCustomers()) {
							$h .= s("Boutique fermée");
						} else {
							$h .= s("Aucune livraison planifiée");
						}
					$h .= '</div>';

				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * ⚠️ Les deux états font la même taille, et c'est celle du repli qui commande : `util-icon` vaut
	 * 2,5 rem, et une boutique sans logo est le cas courant. Même règle que la liste des AMAP
	 * (`amap\ListUi::getLogo()`).
	 */
	protected function getListLogo(Shop $eShop): string {

		if($eShop['logo'] === NULL) {
			return '<div class="util-icon util-icon-round util-icon-commercialisation">'.\Asset::icon('shop').'</div>';
		}

		return ShopUi::getLogo($eShop, '2.5rem', 'util-icon-round');

	}

	public function getSharedTabs(\structure\Structure $eStructure, Shop $eShop): string {

		$tabs = '';

		foreach(['dates' => s("Livraisons"), 'members' => s("Producteurs").' '.\main\DesignUi::getCounter($eShop['cShare']->count(), 'solid')] as $tab => $label) {
			$tabs .= '<a href="'.ShopUi::adminUrl($eStructure, $eShop).'?tab='.$tab.'" class="tab-item '.($eShop['sharedTab'] === $tab ? 'selected' : '').'">'.$label.'</a>';
		}

		return \main\DesignUi::getPageTabs($tabs);

	}

	public function getSharedContent(\structure\Structure $eStructure, Shop $eShop): string {

		$h = '';

		if(
			$eStructure->canManage() and
			$eShop->canShareRead($eStructure)
		) {

			$cRangeStructure = $eShop['ccRange'][$eStructure['id']] ?? new \Collection();

			if($cRangeStructure->empty()) {

				if($eShop['sharedTab'] === 'dates') {
					$buttons = '<a href="/shop/range:create?structure='.$eStructure['id'].'&shop='.$eShop['id'].'" class="btn btn-primary">'.s("Associer un catalogue à cette boutique").'</a>';
				} else {
					$buttons = '';
				}

				$h .= \main\DesignUi::getWelcome(
					s("Bienvenue sur cette boutique collective, {value} !", encode($eStructure['name'])),
					'<p>'.s("Pour commencer à vendre votre production ici, vous devez associer un ou plusieurs de vos catalogues à cette boutique. Ce sont les produits de ces catalogues qui seront proposés aux clients !").'</p>',
					\Asset::svg('main', 'friends/abeille.svg'),
					$buttons
				);

			}

		}

		$h .= match($eShop['sharedTab']) {
			'dates' => $this->getInlineContent($eStructure, $eShop),
			'members' => $this->getMembers($eStructure, $eShop)
		};

		return $h;

	}

	protected function getMembers(\structure\Structure $eStructure, Shop $eShop): string {

		$h = '';

		if(
			$eShop->assertWrite() and
			$eShop['guests'] > 0
		) {
			$h .= \main\DesignUi::getTitle(
				NULL,
				'<div></div>',
				$eShop['inviteFull'] === FALSE ?
					'<a href="/shop/shopInvite:create?shop='.$eShop['id'].'" class="btn btn-outline-primary">'.\Asset::icon('person-plus').' '.s("Inviter un producteur").'</a>' :
					'<a class="btn btn-outline-primary disabled">'.\Asset::icon('person-plus').' '.s("Inviter un producteur").'</a>'
			);

			if($eShop['inviteFull']) {
				$h .= \main\DesignUi::getCallout('info', s("La boutique accueille déjà {value} producteurs, le plus grand nombre possible. Retirez-en un pour en inviter un autre.", ShopSetting::PRODUCERS_MAX));
			}
		}

		$h .= new ShareUi()->getList($eStructure, $eShop, $eShop['cShare'], $eShop['cDepartment']);

		if($eShop->assertWrite()) {
			$h .= new ShareUi()->getInvites($eShop['cInvite']);
		}

		return $h;

	}

	public function getInlineContent(\structure\Structure $eStructure, Shop $eShop): string {

		$createPoint = (
			$eShop['hasPoint'] and
			$eShop['ccPoint']->empty() and
			$eShop['hasDate'] === FALSE and
			$eShop->assertWrite()
		);

		$h = '';

		if($createPoint) {
			$h .= new PointUi()->createFirst($eShop);
		} else if($eShop['welcome'] !== NULL) {
			$h .= $this->getWelcome($eShop);
		}

		if($eShop['hasDate'] === FALSE) {

			if(
				($createPoint === FALSE or $eShop['shared']) and
				$eShop['welcome'] !== Shop::WELCOME_DATE
			) {
				$h .= $this->createFirstDate($eStructure, $eShop);
			}

		} else {
			$h .= $this->getDates($eStructure, $eShop);
		}

		return $h;
	}
	
	protected function getWelcome(Shop $eShop): string {

		$eDate = $eShop['eDateWelcome'];

		[$title, $text, $button, $url] = match($eShop['welcome']) {
			Shop::WELCOME_DATE => [
				s("Bienvenue sur votre boutique en ligne !"),
				s("Programmez votre première livraison, c'est-à-dire la date à laquelle vos clients récupèrent leur commande, et la façon dont ils la récupèrent."),
				s("Ajouter une livraison"),
				'/shop/date:program?shop='.$eShop['id']
			],
			Shop::WELCOME_PRODUCTS => [
				s("Bienvenue sur votre boutique en ligne !"),
				($eDate['deliveryDate'] === NULL) ?
					s("Votre vente en continu est programmée, mais elle ne propose encore aucun produit. Vos clients ne peuvent rien commander tant qu'elle est vide.") :
					s("Votre livraison du {value} est programmée, mais elle ne propose encore aucun produit. Vos clients ne peuvent rien commander tant qu'elle est vide.", \util\DateUi::textual($eDate['deliveryDate'])),
				s("Ajouter des produits"),
				'/catalog/offer:createCollection?date='.$eDate['id']
			],
		};

		return \main\DesignUi::getWelcome(
			$title,
			'<p>'.$text.'</p>',
			\Asset::svg('main', 'friends/abeille.svg'),
			'<a href="'.$url.'" class="btn btn-primary">'.$button.'</a>'
		);

	}

	public function createFirstDate(\structure\Structure $eStructure, Shop $eShop): string {

		if($eShop->assertWrite() === FALSE) {
			return '<div class="util-empty">'.s("Aucune vente n'a encore été démarrée sur cette boutique.").'</div>';
		}

		$h = '';

		if($eShop['shared']) {


			if($eShop['cShare']->empty()) {

				$h .= \main\DesignUi::getBlockEmpty(
					s("Il est trop tôt pour commencer à vendre !"),
					s("Les producteurs invités associent leurs catalogues à la boutique."),
					'<a href="/shop/shopInvite:create?shop='.$eShop['id'].'" class="btn btn-secondary">'.s("Inviter un producteur").'</a>',
					cta: TRUE
				);

			} else {
				
				$checklist = '<ul>';
					$checklist .= '<li>'.s("Vous avez invité des producteurs sur la boutique ?").'</li>';
					$checklist .= '<li>'.s("La personnalisation de la boutique est terminée ?").'</li>';
				$checklist .= '</ul>';

				$h .= '<h2>'.s("Ajouter une première livraison").'</h2>';
				$h .= $checklist;
				$h .= '<p>'.s("Alors c'est le moment de configurer une première livraison à destination de vos clients !").'</p>';
				$h .= '<a href="/shop/date:program?shop='.$eShop['id'].'" class="btn btn-primary">'.s("Configurer une première livraison").'</a>';

			}


		} else {

			$h .= \main\DesignUi::getBlockEmpty(
				s("Aucune livraison sur cette boutique"),
				s("Choisissez une date, une période de commande et les produits que vous proposez."),
				'<a href="/shop/date:program?shop='.$eShop['id'].'" class="btn btn-primary">'.s("Ajouter une première livraison").'</a>'
			);

		}

		return $h;
		
	}
	
	public function getDates(\structure\Structure $eStructure, Shop $eShop): string {

		$isContinuous = $eShop['isContinuousOnly'];
		$select = $eShop['datesSelect'];

		$actions = '';

		if(
			$eShop->assertWrite() and
			$isContinuous === FALSE
		) {

			if($select) {
				$actions .= '<a href="'.ShopUi::adminUrl($eStructure, $eShop).($eShop['eDateRequested']->empty() ? '' : '?date='.$eShop['eDateRequested']['id']).'" class="btn btn-outline-primary">'.\Asset::icon('check2-square').' '.s("Terminé").'</a>';
			} else {

				if($eShop['datesSelectable']) {
					$actions .= '<a href="'.ShopUi::adminUrl($eStructure, $eShop).'?'.($eShop['eDateUnfolded']->empty() ? '' : 'date='.$eShop['eDateUnfolded']['id'].'&').'select=1" class="btn btn-outline-primary">'.\Asset::icon('check2-square').' '.s("Sélectionner").'</a> ';
				}

				$actions .= '<a data-dropdown="bottom-end" class="btn btn-outline-primary dropdown-toggle">'.\Asset::icon('plus-circle').' '.s("Nouvelle livraison").'</a>';
				$actions .= '<div class="dropdown-list">';

					$actions .= '<a href="/shop/date:program?shop='.$eShop['id'].'" class="dropdown-item">'.s("Programmer des livraisons").'</a>';

					if($eShop['cDateLast']->notEmpty()) {

						$actions .= '<div class="dropdown-divider"></div>';
						$actions .= '<div class="dropdown-subtitle">'.s("Créer à partir d'une livraison précédente").'</div>';

						foreach($eShop['cDateLast'] as $eDate) {
							$actions .= '<a href="/shop/date:create?shop='.$eShop['id'].'&continuous=0&date='.$eDate['id'].'" class="dropdown-item">'.\Asset::icon('chevron-right').' '.s("Livraison du {value}", \util\DateUi::textual($eDate['deliveryDate'])).'</a>';
						}

					}

				$actions .= '</div>';

			}

		}

		$h = \main\DesignUi::getTitle(
			$eShop['shared'] ? NULL : 'h2',
			$eShop['shared'] ? '<div></div>' : ($isContinuous ? s("Livraison") : s("Livraisons")),
			'<div>'.$actions.'</div>',
			attributes: ['id' => 'shop-dates']
		);

		if($eShop['cDateUpcoming']->empty()) {
			$h .= $this->getUpcomingEmpty($eShop);
		}

		$h .= new DateUi()->getDecks($eStructure, $eShop);

		return $h;

	}

	protected function getUpcomingEmpty(Shop $eShop): string {

		$eDatePastLast = $eShop['eDatePastLast'];

		$hasCopy = (
			$eShop->assertWrite() and
			$eDatePastLast->notEmpty() and
			$eDatePastLast->acceptCopy() and
			$eDatePastLast->isCopyUpcoming()
		);

		$text = '';
		if($eShop['eDatePastLast']->notEmpty()) {
			$text .= s("La dernière livraison a eu lieu le {value}.", lcfirst(\util\DateUi::getDayName(date('N', strtotime($eShop['eDatePastLast']['deliveryDate'])))).' '.\util\DateUi::textual($eShop['eDatePastLast']['deliveryDate'])).' ';
		}
		$text .= s("Vos clients ne voient plus rien à commander sur la boutique.");

		$buttons = '';
		if($eShop->assertWrite()) {
			if($hasCopy) {
				$deliveryDate = $eDatePastLast->getCopyDates()['deliveryDate'];
				$buttons .= '<a href="/shop/date:create?shop='.$eShop['id'].'&continuous=0&date='.$eDatePastLast['id'].'" class="btn btn-primary">'.s("Créer la livraison du {value}", lcfirst(\util\DateUi::getDayName(date('N', strtotime($deliveryDate)))).' '.\util\DateUi::textual($deliveryDate, \util\DateUi::DAY_MONTH)).'</a>';
			}
			$buttons .= '<a href="/shop/date:createCollection?shop='.$eShop['id'].'" class="btn '.($hasCopy ? 'btn-outline-primary' : 'btn-primary').'">'.s("Programmer des livraisons").'</a>';
		}

		return \main\DesignUi::getBlockEmpty(s("Aucune livraison à venir"), $text, $buttons);

	}
	
}
?>
