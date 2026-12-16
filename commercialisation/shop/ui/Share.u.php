<?php
namespace shop;

class ShareUi {

	public function getList(\structure\Structure $eStructure, Shop $eShop, \Collection $cShare, \Collection $cDepartment): string {

		$eShop->expects(['guests']);

		$h = '';

		if(
			$eShop->assertWrite() and
			$eShop['guests'] === 0
		) {

			$h .= \main\DesignUi::getWelcome(
				s("Invitez des producteurs sur la boutique"),
				'<p>'.($cShare->empty() ? s("Il n'y a encore aucun producteur sur votre boutique collective.") : s("Vous êtes pour l'instant le seul producteur de votre boutique collective.")).'</p>',
				\Asset::svg('main', 'friends/abeille.svg'),
				'<a href="/shop/shopInvite:create?shop='.$eShop['id'].'" class="btn btn-primary">'.\Asset::icon('person-plus').' '.s("Inviter un producteur").'</a>'
			);

		}

		if($cShare->notEmpty()) {
			$h .= $this->getStructures($eStructure, $eShop, $cShare, $cDepartment);
		} else if($eShop->assertWrite() === FALSE) {
			$h .= '<div class="util-empty">'.s("Il n'y a pas encore de producteur sur cette boutique.").'</div>';
		}

		return $h;

	}

	public function getStructures(\structure\Structure $eStructure, Shop $eShop, \Collection $cShare, \Collection $cDepartment): string {

		$sortable = ($eShop->assertWrite() and $cShare->count() > 1);

		if($sortable) {
			\Asset::lib('util', 'Sortable-1.11.0.js');
			\Asset::js('shop', 'share.js');
		}

		$h = '<div class="util-cards util-cards-1"'.($sortable ? ' data-shop="'.$eShop['id'].'" onrender="ShopShare.initSort(this)"' : '').'>';

			foreach($cShare as $eShare) {

				$eShare->expects(['products']);

				$cRange = $eShop['ccRange'][$eShare['structure']['id']] ?? new \Collection();
				$selected = ($eShare['structure']->is($eStructure));
				$canAssociate = ($selected and $eStructure->canManage());
				$hasFold = ($cRange->notEmpty() or $canAssociate);

				$summary = $cRange->empty() ?
					s("Aucun catalogue associé à la boutique") :
					p("{value} catalogue", "{value} catalogues", $cRange->count()).' · '.p("{value} produit", "{value} produits", $eShare['products']);

				$h .= '<div class="util-deck'.($hasFold ? ' util-deck-open' : '').'" data-share-id="'.$eShare['id'].'">';

					$title = '<span><span data-share-position>'.$eShare['position'].'</span>. '.encode($eShare['structure']['name']).'</span>';

					if($selected) {
						$title .= '  <span class="badge badge-primary">'.s("Votre structure").'</span>';
					}

					$h .= \main\DesignUi::getDeckHeadVisual(
						($sortable ? \main\DesignUi::getDragHandle() : '').\structure\StructureUi::getLogo($eShare['structure'], '2.5rem'),
						$title,
						($eShare['label'] !== NULL ? encode($eShare['label']).' · ' : '').$summary,
						aside: $this->getGestures($eShop, $eShare) ?: NULL
					);

					if($hasFold) {

						$h .= '<div class="util-deck-fold">';

							foreach($cRange as $eRange) {
								$h .= $this->getRange($eRange, $cDepartment);
							}

							if($canAssociate) {
								$h .= '<div class="util-deck-content">';
									$h .= '<a href="/shop/range:create?structure='.$eStructure['id'].'&shop='.$eShop['id'].'" class="btn btn-outline-primary btn-sm">';
										$h .= $cRange->empty() ? s("Associer un premier catalogue à la boutique") : s("Associer un autre catalogue");
									$h .= '</a>';
								$h .= '</div>';
							}

						$h .= '</div>';

					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getInvites(\Collection $cInvite): string {

		if($cInvite->empty()) {
			return '';
		}

		$h = '<div class="util-cards util-cards-1 mt-2">';

			foreach($cInvite as $eInvite) {

				$name = ($eInvite['email'] !== NULL) ? encode($eInvite['email']) : s("Invitation sans adresse e-mail");

				$h .= '<div class="util-deck">';

					$items = '';
					if($eInvite->acceptResend() and $eInvite->canWrite()) {
						$items .= '<a data-ajax="/structure/invite:doResend" post-id="'.$eInvite['id'].'" class="dropdown-item">'.s("Renvoyer l'invitation").'</a>';
					}
					$items .= \util\TextUi::copy('#shop-invite-link-'.$eInvite['id'], s("Lien copié"), s("Copier le lien d'invitation"), 'dropdown-item', icon: FALSE);
					if($eInvite->assertDelete()) {
						$items .= '<div class="dropdown-divider"></div>';
						$items .= '<a data-ajax="/structure/invite:doDelete" post-id="'.$eInvite['id'].'" data-confirm="'.s("Voulez-vous réellement annuler cette invitation ?").'" class="dropdown-item">'.s("Annuler l'invitation").'</a>';
					}

					$h .= \main\DesignUi::getDeckHeadVisual(
						'',
						$name,
						[
							s("Code d'invitation <b>{value}</b>", encode($eInvite['key'])),
							$eInvite->acceptExpired()
								? '<span class="badge badge-outline badge-info">'.s("En attente depuis le {value}", \util\DateUi::numeric($eInvite['createdAt'], \util\DateUi::DATE)).'</span>'
								: '<span class="badge badge-expired">'.s("Expirée le {value}", \util\DateUi::numeric($eInvite['expiresAt'])).'</span>'
						],
						aside: '<div class="hide" id="shop-invite-link-'.$eInvite['id'].'">'.$eInvite->getLink().'</div>'.\main\DesignUi::getGear($items, $name)
					);

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getGestures(Shop $eShop, Share $eShare): string {

		if($eShop->assertWrite()) {

			$items = '<a href="/shop/share:update?id='.$eShare['id'].'" class="dropdown-item">'.s("Paramétrer le producteur").'</a>';
			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<a data-ajax="/shop/share:doDelete" post-id="'.$eShare['id'].'" data-confirm="'.s("Le producteur n'aura plus accès à la boutique et les clients ne pourront plus commander ses produits. Voulez-vous continuer ?").'" class="dropdown-item">'.s("Retirer le producteur de la boutique").'</a>';

			return \main\DesignUi::getGear($items);

		}

		if($eShare->isSelf()) {

			$items = '<a href="/shop/share:update?id='.$eShare['id'].'" class="dropdown-item">'.s("Paramétrer la boutique").'</a>';
			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<a data-ajax="/shop/share:doDelete" post-id="'.$eShare['id'].'" data-confirm="'.s("Voulez-vous réellement quitter cette boutique collective ?").'" class="dropdown-item">'.s("Quitter cette boutique").'</a>';

			return \main\DesignUi::getGear($items);

		}

		return '';

	}

	protected function getRange(Range $eRange, \Collection $cDepartment): string {

		$eCatalog = $eRange['catalog'];

		$h = '<div class="util-deck-row">';

			$h .= '<span class="util-deck-row-name">';
				$h .= '<a href="/catalog/catalog:show?id='.$eCatalog['id'].'">'.encode($eCatalog['name']).'</a>';
				$h .= ' <small class="color-muted">/ '.p("{value} produit", "{value} produits", $eCatalog['offers']).'</small>';
			$h .= '</span>';

			if($cDepartment->notEmpty()) {

				$department = $eRange['department']->empty() ? s("Pas de rayonnage") : encode($cDepartment[$eRange['department']['id']]['name']);

				$h .= '<span>';

					if($eRange->canWrite()) {

						if($eRange['department']->notEmpty()) {
							$h .= \product\CategoryUi::getVignette($cDepartment[$eRange['department']['id']], '1.75rem').'  ';
						}

						$h .= '<a data-dropdown="bottom-start" class="shop-share-range-department dropdown-toggle">';
							$h .= $department;
						$h .= '</a>';
						$h .= '<div class="dropdown-list">';
							foreach($cDepartment as $eDepartment) {
								$h .= '<a data-ajax="/shop/range:doUpdateDepartment" post-id="'.$eRange['id'].'" post-department="'.$eDepartment['id'].'" class="dropdown-item '.(($eRange['department']->notEmpty() and $eDepartment->is($eRange['department'])) ? 'selected' : '').'">'.\product\CategoryUi::getVignette($eDepartment, '2rem').'  '.encode($eDepartment['name']).'</a>';
							}
							$h .= '<a data-ajax="/shop/range:doUpdateDepartment" post-id="'.$eRange['id'].'" post-department="" class="dropdown-item '.($eRange['department']->empty() ? 'selected' : '').'"><i>'.s("Pas de rayonnage").'</i></a>';
						$h .= '</div>';

					} else {
						$h .= $department;
					}

				$h .= '</span>';

			}

			$h .= '<span>'.new RangeUi()->toggle($eRange).'</span>';

			$h .= '<span>';
				if($eRange->canWrite()) {
					$h .= '<a href="/shop/range:dissociate?id='.$eRange['id'].'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('trash-fill').'</a>';
				} else {
					$h .= '<a class="btn btn-only-icon btn-outline-primary disabled">'.\Asset::icon('trash-fill').'</a>';
				}
			$h .= '</span>';

		$h .= '</div>';

		return $h;

	}

	public function update(Share $eShare): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/shop/share:doUpdate');

		$h .= $form->hidden('id', $eShare['id']);

		if($eShare->isSelf()) {
			$h .= ShopUi::getPaymentMethodInfo();
			$h .= $form->dynamicGroup($eShare, 'paymentMethod');
		} else {
			$h .= $form->dynamicGroup($eShare, 'label');
		}

		$h .= $form->group(
			content: $form->submit(s("Enregistrer"))
		);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-share-update',
			title: $eShare->isSelf() ? s("Paramétrer la boutique") : s("Paramétrer le producteur"),
			body: $h
		);
	}

	public static function p(string $property): \PropertyDescriber {

		$d = Share::model()->describer($property, [
			'label' => s("Activité"),
			'paymentMethod' => s("Mode de règlement"),
		]);

		switch($property) {

			case 'label' :
				$d->placeholder = s("Ex. : Maraîcher, Arboricultrice...");
				$d->labelAfter = \util\FormUi::info(s("Si elle est défini, l'activité de ce producteur sera indiquée aux clients sur la boutique"));
				break;

			case 'paymentMethod' :
				$d->values = fn(Share $e) => $e['cPaymentMethod'] ?? $e->expects(['cPaymentMethod']);
				$d->placeholder = s("Non défini");
				break;

		}

		return $d;

	}
}