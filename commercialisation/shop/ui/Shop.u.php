<?php
namespace shop;

class ShopUi {

	use \Notifiable;

	public function __construct() {

		\Asset::css('shop', 'shop.css');
		\Asset::js('shop', 'shop.js');

	}

	public function update(Shop $eShop, \structure\Structure $eStructure, \Collection $cCustomize, \selling\Sale $eSaleExample): string {

		$h = '<div class="tabs tabs-v" id="selling-configure" onrender="'.encode('Lime.Tab.restore(this, "settings", '.(get_exists('tab') ? '"'.GET('tab', ['settings', 'departments', 'payment', 'terms', 'mail'], 'settings').'"' : 'null').')').'">';

			$h .= '<div class="tabs-item tabs-item-sticky">';
				$h .= \main\DesignUi::getTabItem('settings', s("Général"), TRUE);
				if($eShop['shared']) {
					$h .= \main\DesignUi::getTabItem('departments', s("Rayonnage"));
					}
				$payment = s("Modes de règlement");
				if($eShop['shared'] === FALSE) {
					$payment .= ' '.\main\DesignUi::getCounter($eShop->countPaymentMethods(), 'solid');
				}
				$h .= \main\DesignUi::getTabItem('payment', $payment);
				$h .= \main\DesignUi::getTabItem('terms', s("Conditions de vente"));
				$h .= \main\DesignUi::getTabItem('mail', s("E-mails"));
			$h .= '</div>';

			$h .= '<div class="tab-panel util-block selected" data-tab="settings">';
				$h .= $this->updateGeneral($eShop, $eStructure);
			$h .= '</div>';

			if($eShop['shared']) {

				$h .= '<div class="tab-panel util-block" data-tab="departments">';
					$h .= new DepartmentUi()->getManage($eShop, $eShop['cDepartment']);
				$h .= '</div>';

			}

			$h .= '<div class="tab-panel util-block" data-tab="payment">';
				$h .= $this->updatePayment($eShop, $eStructure);
			$h .= '</div>';

			$h .= '<div class="tab-panel util-block" data-tab="terms">';
				$h .= $this->updateTerms($eShop);
			$h .= '</div>';

			$h .= '<div class="tab-panel util-block" data-tab="mail">';
				$h .= $this->updateMail($eShop, $cCustomize, $eSaleExample);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function updateGeneral(Shop $eShop, \structure\Structure $eStructure): string {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/shop/configuration:doUpdate');

		$h .= $form->hidden('id', $eShop['id']);

		$h .= $form->group(
			self::p('logo')->label,
			new ShopLogoUi()->getCamera($eShop, size: '15rem')
		);

		$h .= $form->group(
			self::p('banner')->label.\util\FormUi::info(s("Ce bandeau est affiché en haut de votre boutique et chaque thème l'utilise à sa façon.")),
			new ShopBannerUi()->getCamera($eShop, width: '24rem', height: '8rem')
		);

		$h .= $form->dynamicGroups($eShop, ['name', 'type', 'fqn', 'email'], [
			'type' => self::getTypeDescriber($eStructure, 'update')
		]);

		$h .= $form->dynamicGroups($eShop, ['openingFrequencySeveral', 'openingDelivery']);

		$update = ['description'];
		if($eShop->acceptAnonymous()) {
			$update[] = 'anonymous';
		}
		$update = array_merge($update, ['approximate', 'productInput', 'outOfStock', 'datesNotOpen', 'accurateStock', 'preserveCategory']);

		if(
			$eShop->acceptCustomTabs() and
			$eShop->acceptFeature(\structure\Structure::FEATURE_DESIGN)
		) {
			$update[] = 'customTabs';
		}

		$update = array_merge($update, ['orderMin', 'shipping', 'shippingUntil', 'hasPoint', 'comment', 'commentCaption']);

		if($eShop['shared']) {
			array_delete($update, 'shipping');
			array_delete($update, 'shippingUntil');
		}

		$h .= $form->dynamicGroups($eShop, $update, [
			'comment' => function(\PropertyDescriber $d) {
				$d->attributes['callbackRadioAttributes'] = fn() => ['onclick' => 'ShopManage.changeComment(this)'];
			},
			'commentCaption' => $eShop['comment'] ? NULL : function(\PropertyDescriber $d) {
				$d->group['class'] = 'hide';
			}
		]);

		if($eShop->isShared()) {

			$h .= '<div class="util-block">';
				$h .= $form->group(content: '<h3>'.s("Paramétrage spécifique à la boutique collective").'</h3>');
				$h .= $form->dynamicGroups($eShop, ['sharedGroup', 'sharedExport']);
			$h .= '</div>';

		}

		$h .= $form->group(
			s("Limiter l'accès à cette boutique à certains clients seulement").\util\FormUi::info(s("Seuls les clients que vous aurez choisis pourront accéder à cette boutique.")),
			new \selling\CustomerUi()->getLimitFields($form, $eShop)
		);

		$h .= '<br/>';

		$h .= $form->group(
			content: $form->submit(s("Mettre à jour la boutique"))
		);

		$h .= $form->close();

		return $h;

	}

	protected function updatePayment(Shop $eShop, \structure\Structure $eStructure): string {

		$h = '<h2>'.s("Modes de règlement").'</h2>';

		if($eShop->acceptSharedCard()) {
			$h .= $this->updateSharedPayment($eShop);
		} else if($eShop['hasPayment']) {
			$h .= $this->updateActivePayment($eShop, $eStructure);
		} else {
			$h .= $this->updateInactivePayment($eShop);
		}

		return $h;

	}

	protected function updateActivePayment(Shop $eShop, \structure\Structure $eStructure): string {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/shop/configuration:doUpdatePayment');

		$h .= $form->hidden('id', $eShop['id']);

		$h .= $form->group(content: '<h3>'.s("Paiement en direct avec le producteur").'</h3>');

		$h .= $form->dynamicGroup($eShop, 'paymentOffline');
		$h .= $form->dynamicGroup($eShop, 'paymentOfflineHow', function(\PropertyDescriber $d) use($eShop) {
			$d->group['class'] = $eShop['paymentOffline'] ? '' : 'hide';
		});

		$h .= $form->group(content: '<h3>'.s("Paiement par virement bancaire").'</h3>');

		$content = '<p>'.s("Le paiement par virement bancaire fonctionne selon le principe suivant :").'</p>';
		$content .= '<ol>';
			$content .= '<li>'.s("Vos clients passent leurs commandes sans les régler immédiatement").'</li>';
			$content .= '<li>'.s("Chaque début de mois, vous leur éditez une facture que vous pouvez envoyer automatiquement par e-mail").'</li>';
			$content .= '<li>'.s("Vous faites le rapprochement entre votre compte bancaire habituel et les factures éditées pour vérifier que tous vos clients ont bien réglé leur facture").'</li>';
		$content .= '</ol>';
		$content .= '<p>'.s("Le paiement par virement bancaire est surtout intéressant pour vos clients qui passent plusieurs commandes dans le mois et pour vous éviter les commissions liées au paiement par carte bancaire.").'</p>';

		$h .= $form->group(content: '<div class="util-block-info">'.$content.'</div>');

		$h .= $form->dynamicGroup($eShop, 'paymentTransfer');
		$h .= $form->dynamicGroup($eShop, 'paymentTransferHow', function(\PropertyDescriber $d) use($eShop) {
			$d->group['class'] = $eShop['paymentTransfer'] ? '' : 'hide';
		});

		$h .= '<br/>';

		if($eShop->acceptWallet()) {

			$h .= $form->group(content: '<h3>'.s("Paiement avec la cagnotte").'</h3>');

			if($eStructure->conf(\structure\Feature::class)['hasWallet']) {

				$content = '<p>'.s("Vous pouvez autoriser vos clients à payer avec leur cagnotte sur cette boutique. Notez que les clients ne peuvent pas fractionner leur achat entre plusieurs modes de règlement.").'</p>';
				$content .= '<p>'.s("Pour éviter que vos clients soient bloqués au moment de leur commande si leur cagnotte est trop faible, vous pouvez autoriser les cagnottes à afficher un solde négatif ou permettre à vos clients de recharger leur cagnotte par carte bancaire <link>dans les paramétres de votre ferme</link>.", ['link' => '<a href="/selling/configuration:updateWallet?id='.$eStructure['id'].'">']).'</p>';

				$h .= $form->group(content: '<div class="util-block-info">'.$content.'</div>');

				$h .= $form->dynamicGroup($eShop, 'paymentWallet');

			} else {
				$h .= '<p>'.s("Ce mode de règlement n'est pas activable car vous n'avez ouvert de cagnotte pour aucun de vos clients particuliers.").'</p>';
			}

			$h .= '<br/>';

		}

		$h .= $form->group(content: '<h3>'.s("Paiement en ligne par carte bancaire").'</h3>');

		if(
			$eShop['hasCardPartner'] === FALSE and
			$eShop['isSumupReconnect'] === FALSE
		) {

			$content = '<p>'.s("Pour utiliser les options suivantes, vous avez besoin de relier préalablement votre compte Stripe ou SumUp.").'</p>';
			$content .= '<a href="'.\structure\StructureUi::urlPaymentStripe($eShop['structure']).'" class="btn btn-outline-primary" target="_blank">'.s("Configurer le paiement en ligne").'</a>';

			$h .= $form->group(content: '<div class="util-block-info">'.$content.'</div>');

		}

		$h .= $form->dynamicGroup($eShop, 'paymentCard');

		if(
			$eShop['hasStripe'] === FALSE and
			$eShop['isSumupReconnect']
		) {
			$h .= $form->group(content: self::getPartnerReconnect($eShop['structure'], \payment\Link::SUMUP));
		}

		// Le rappel suit le prestataire de la structure, et ShopManage.updatePayment() le montre avec la carte
		if($eShop['hasStripe']) {

			$warning = '<div class="util-block-info">'.\payment\PartnerUi::getWarning(\payment\Link::STRIPE).'</div>';

			$h .= $this->getPaymentCardWarning($form, $eShop, \payment\Configuration::STRIPE, $warning);

		}

		if($eShop['isSumupPayable']) {
			$h .= $this->getPaymentCardWarning($form, $eShop, \payment\Configuration::SUMUP, '<div class="util-block-info">'.\payment\PartnerUi::getWarning(\payment\Link::SUMUP).'</div>');
		}

		$h .= '<br/>';

		$h .= $form->group(
			content: $form->submit(s("Mettre à jour le paiement"))
		);

		$hasPayment = '<div class="util-block-info mt-2" id="shop-payment-disabled">';
			$hasPayment .= '<h4>'.s("Désactiver le choix du mode de règlement").'</h4>';
			$hasPayment .= '<p>'.s("Vos clients doivent choisir explicitement un mode de règlement sur votre boutique, parmi ceux que vous avez activés. Vous pouvez <link>désactiver la page de choix du mode de règlement</link> si vous n'acceptez que le paiement en direct et que vous souhaitez simplifier l'interface de commande en ligne pour vos clients.", ['link' => '<a data-ajax="/shop/:doUpdatePayment" post-id="'.$eShop['id'].'" post-has-payment="0" data-confirm="'.s("Souhaitez-vous réellement désactiver la page de choix du mode de règlement sur votre boutique ?").'">']).'</p>';
		$hasPayment .= '</div>';

		$h .= $form->group(content: $hasPayment);

		$h .= $form->close();

		return $h;

	}

	// Les deux prestataires sont reliés et la structure n'en a choisi aucun : le message de l'écran et celui du refus
	public static function getCardPartnerNone(\structure\Structure $eStructure): string {
		return s("Définissez avant quel moyen de paiement vous souhaitez utiliser par défaut, Stripe ou SumUp, <link>dans les paramètres du paiement par carte</link>.", ['link' => '<a href="'.\structure\StructureUi::urlPaymentStripe($eStructure).'">']);
	}

	private static function getPartnerReconnect(\structure\Structure $eStructure, string $partner): string {

		$name = \payment\PartnerUi::getName($partner);

		$reconnect = s("Pour utiliser le paiement par carte via {partner} dans la boutique en ligne, votre compte {partner} doit être reconnecté avec les autorisations nécessaires.", ['partner' => $name]);

		if($eStructure->canManage()) {
			$reconnect .= ' '.\payment\PartnerUi::getConnectButton($eStructure, $partner, s("Reconnecter mon compte {partner}", ['partner' => $name]), '');
		}

		return \util\FormUi::info($reconnect);

	}

	private function getPaymentCardWarning(\util\FormUi $form, Shop $eShop, string $partner, string $content): string {

		$eShop->expects(['cardPartner']);

		// Un seul prestataire encaisse : le rappel d'un autre contredirait le sien
		if($eShop['cardPartner'] !== $partner) {
			return '';
		}

		return $form->group(content: $content, attributes: [
			'class' => $eShop['paymentCard'] ? '' : 'hide',
			'data-card-partner' => $partner
		]);

	}

	/**
	 * La carte d'une boutique collective, encaissée par chaque producteur sur son compte Stripe : l'écran nomme d'abord
	 * ceux qui doivent encore le relier ou finir leur dossier chez Stripe, la carte ne s'activant qu'une fois tous reliés
	 * et autorisés à encaisser. Le mode de règlement par défaut
	 * d'une boutique collective est celui de chaque producteur (`Share::paymentMethod`), jamais celui de la boutique.
	 */
	protected function updateSharedPayment(Shop $eShop): string {

		$eShop->expects(['cShare', 'cShareUnlinked', 'sharesPending', 'isSharedCardLinked']);

		$producers = $eShop['cShare']->count();
		$unlinked = $eShop['cShareUnlinked']->count();

		$h = '<h3>'.s("Paiement en ligne par carte bancaire").'</h3>';

		if($producers === 0) {

			$h .= '<div class="util-block-todo">';
				$h .= '<h4>'.s("Aucun producteur ne vend encore sur la boutique").'</h4>';
				$h .= '<p>'.s("La carte bancaire est proposée lorsque chaque producteur de la boutique a relié son compte Stripe en 1 clic, dans les paramètres de sa structure.").'</p>';
			$h .= '</div>';

		} else if($unlinked > 0) {

			// Un producteur relié dont Stripe n'a pas validé le dossier n'a rien à relier : son dossier reste à finir chez Stripe
			$pending = $eShop['sharesPending'];

			$h .= '<div class="util-block-todo">';

				if($unlinked === 1 and $pending === 1) {

					$h .= '<h4>'.s("{value} doit finir son dossier chez Stripe", encode($eShop['cShareUnlinked']->first()['structure']['name'])).'</h4>';

					// Un compte qui cesse d'encaisser éteint la carte (`stripe\StripeLib::writeCharges()`), que l'organisatrice rallume
					$h .= '<p>'.($eShop['paymentCard'] ?
						s("La carte bancaire est proposée lorsque Stripe a validé le dossier de chaque producteur de la boutique.") :
						s("Vous pourrez activer la carte bancaire lorsque Stripe aura validé le dossier de chaque producteur de la boutique.")
					).'</p>';

				} else {

					if($unlinked === 1) {
						$h .= '<h4>'.s("{value} doit relier son compte Stripe", encode($eShop['cShareUnlinked']->first()['structure']['name'])).'</h4>';
					} else if($pending > 0) {
						$h .= '<h4>'.s("{value} producteurs ne peuvent pas encaisser par carte bancaire", $unlinked).'</h4>';
					} else {
						$h .= '<h4>'.s("{value} producteurs doivent relier leur compte Stripe", $unlinked).'</h4>';
					}

					if($pending > 0) {
						$h .= '<p>'.($eShop['paymentCard'] ?
							s("La carte bancaire est proposée lorsque chaque producteur de la boutique a relié son compte Stripe et que Stripe a validé son dossier.") :
							s("Vous pourrez activer la carte bancaire lorsque chaque producteur de la boutique aura relié son compte Stripe et que Stripe aura validé son dossier.")
						).'</p>';
					} else {
						$h .= '<p>'.p("La carte bancaire n'est proposée que lorsque le producteur de la boutique a relié son compte Stripe en 1 clic, dans les paramètres de sa structure.", "La carte bancaire n'est proposée que lorsque les {value} producteurs de la boutique ont relié leur compte Stripe en 1 clic, dans les paramètres de leur structure.", $producers).'</p>';
					}

				}

				if($unlinked > 1) {

					$rows = '';

					foreach($eShop['cShareUnlinked'] as $eShare) {

						$cells = '<span>'.encode($eShare['structure']['name']).'</span>';
						$cells .= '<span class="color-todo">'.\Asset::icon('exclamation-circle').' '.match($eShare['cardState']) {
							SharedCardLib::SHARE_UNLINKED => s("À relier"),
							SharedCardLib::SHARE_LOST => s("À reconnecter"),
							SharedCardLib::SHARE_PENDING => s("Dossier à finir")
						}.'</span>';

						$rows .= \main\DesignUi::getRow('div', $cells);

					}

					$h .= \main\DesignUi::getRows($rows);

				}

			$h .= '</div>';

		}

		$form = new \util\FormUi();

		$h .= $form->openAjax('/shop/configuration:doUpdateSharedCard');

			$h .= $form->hidden('id', $eShop);
			$h .= $form->dynamicGroup($eShop, 'paymentCard');

			// La carte s'éteint toujours, elle ne s'allume qu'avec tous les producteurs reliés
			if(
				$eShop['isSharedCardLinked'] or
				$eShop['paymentCard']
			) {
				$h .= $form->group(content: $form->submit(s("Mettre à jour le paiement")));
			}

		$h .= $form->close();

		return $h;

	}

	private static function getSharedCardInfo(Shop $eShop): string {

		$eShop->expects(['cShareLinked', 'sharesPending']);

		// Un producteur dont Stripe n'a pas validé le dossier est relié, mais n'encaisse pas : `cShareLinked` l'écarte.
		// La carte allumée ne lui est pas proposée non plus (`SharedPaymentLib::isCardPayable()`)
		if($eShop['sharesPending'] > 0) {

			if($eShop['cShareLinked']->empty()) {
				return s("Aucun producteur de la boutique ne peut encaisser par carte bancaire.");
			}

			return p("{value} producteur sur {total} peut encaisser par carte bancaire.", "{value} producteurs sur {total} peuvent encaisser par carte bancaire.", $eShop['cShareLinked']->count(), ['total' => $eShop['cShare']->count()]);

		}

		if($eShop['paymentCard']) {
			return s("Vos clients choisissent à la commande entre la carte bancaire et le règlement en direct avec chaque producteur. Chaque producteur reçoit sa part sur son propre compte Stripe.");
		}

		if($eShop['isSharedCardLinked']) {
			return p("Le producteur de la boutique a relié son compte Stripe en 1 clic.", "Les {value} producteurs de la boutique ont relié leur compte Stripe en 1 clic.", $eShop['cShare']->count());
		}

		if($eShop['cShareLinked']->empty()) {
			return s("Aucun producteur n'a encore relié son compte Stripe en 1 clic.");
		}

		return p("{value} producteur sur {total} a relié son compte Stripe en 1 clic.", "{value} producteurs sur {total} ont relié leur compte Stripe en 1 clic.", $eShop['cShareLinked']->count(), ['total' => $eShop['cShare']->count()]);

	}

	protected function updateInactivePayment(Shop $eShop): string {

		$h = $this->updateInactivePaymentInfo($eShop);

		// Une boutique collective n'a pas de mode par défaut, chaque producteur choisit le sien
		if($eShop->isPersonal()) {
			$h .= '<br/>';
			$h .= $this->getPaymentMethodForm($eShop);
		}

		return $h;

	}

	private function getPaymentMethodForm(Shop $eShop): string {

		$form = new \util\FormUi();

		$h = '<h3>'.s("Définir un mode de règlement par défaut pour la boutique").'</h3>';

		$h .= self::getPaymentMethodInfo();

		$h .= $form->openAjax('/shop/configuration:doUpdatePaymentMethod');
			$h .= $form->hidden('id', $eShop['id']);
			$h .= $form->dynamicGroup($eShop, 'paymentMethod');
			$h .= $form->group(content: $form->submit(s("Enregistrer")));
		$h .= $form->close();

		return $h;

	}

	protected function updateInactivePaymentInfo(Shop $eShop): string {

		$h = '<div class="util-block-info">';
			if($eShop->isPersonal()) {
				$h .= '<h4>'.s("Le choix du mode de règlement est désactivé sur votre boutique").'</h4>';
				$h .= '<p>'.s("Vos clients n'ont actuellement pas besoin de choisir de mode de règlement lorsqu'ils commandent sur la boutique, c'est à vous de les informer de la façon dont ils peuvent régler leurs commandes.").'</p>';
				$h .= '<a data-ajax="/shop/:doUpdatePayment" post-id="'.$eShop['id'].'" post-has-payment="1" data-confirm="'.s("Souhaitez-vous réellement réactiver la page de choix du mode de règlement sur votre boutique ?").'" class="btn btn-outline-primary">'.s("Réactiver le choix du mode de règlement").'</a>';
			} else {
				$h .= '<h4>'.s("Le choix du mode de règlement par le client n'est pas activable sur les boutiques collectives").'</h4>';
				$h .= '<p>'.s("C'est à vous d'informer vos clients de la façon dont ils peuvent régler leurs commandes.<br/>Chaque producteur peut choisir le mode de règlement appliqué à ses ventes sur cette boutique, depuis la liste des producteurs.").'</p>';
			}
		$h .= '</div>';

		return $h;

	}

	public static function getPaymentMethodInfo(): string {

		return '<p class="util-helper">'.s("Vous pouvez choisir un mode de règlement qui sera appliqué aux ventes que vous réaliserez dans cette boutique. Attention, les modes de règlement par défaut des clients sont prioritaires par rapport au mode de règlement choisi pour la boutique.").'</p>';

	}

	protected function updateTerms(Shop $eShop): string {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/shop/configuration:doUpdateTerms');

		$h .= $form->hidden('id', $eShop['id']);

		$h .= '<h2>'.s("Conditions générales de vente").'</h2>';
		$h .= '<div class="util-block-info">';
			$h .= '<p>'.s("Dès lors que vous ajoutez des conditions générales de vente à votre boutique, celles-ci sont proposées en lecture à vos clients au moment où ils valident leur commande. Vous avez également la possibilité de demander à vos clients de les accepter explicitement.").'</p>';
		$h .= '</div>';

		if($eShop['terms'] === NULL) {
			$h .= '<div class="util-empty">';
				$h .= '<p>'.s("Actuellement, vous n'avez pas ajouté de conditions générales de vente à votre boutique.").'</p>';
			$h .= '</div>';
		} else {
			$h .= '<div class="util-block-success">';
				$h .= '<p>'.s("Vous avez configuré des conditions générales de vente d'une longueur de {value} caractères.", mb_strlen(strip_tags($eShop['terms']))).'</p>';
			$h .= '</div>';
		}

		$h .= $form->dynamicGroups($eShop, ['terms', 'termsField']);

		$h .= '<br/>';

		$h .= $form->group(
			content: $form->submit(s("Mettre à jour les conditions de vente"))
		);

		$h .= $form->close();

		return $h;

	}

	public function updateMail(Shop $eShop, \Collection $cCustomize, \selling\Sale $eSaleExample): string {

		$h = '';

		$form = new \util\FormUi();

		$h .= '<h2>'.s("Configuration des e-mails").'</h2>';

		$h .= $form->openAjax('/shop/configuration:doUpdateEmail');

		$h .= $form->hidden('id', $eShop['id']);
		$h .= $form->dynamicGroups($eShop, ['emailNewSale', 'emailEndDate']);
		$h .= OpenUi::getSettings($form, $eShop);

		$h .= $form->group(
			content: $form->submit(s("Enregistrer les modifications"))
		);

		$h .= $form->close();

		$h .= '<br/>';

		$h .= '<h2>'.s("Personnalisation des e-mails").'</h2>';

		$form = new \util\FormUi();

		$h .= '<div class="util-block-info">';
			$h .= '<p>';
				$h .= s("Vous pouvez personnaliser le contenu des e-mails envoyés à vos clients lorsqu'ils commandent dans votre boutique, en fonction du mode de livraison choisi.");
				if($eShop['hasPayment']) {
					$h .= ' '.s("Le contenu des e-mails envoyés dépend aussi du mode de règlement sélectionné par le client, si vous avez activé différentes modes de règlement sur votre boutique.");
				}
				$h .= '</p>';
			if($eShop['hasPayment']) {
				$h .= $form->open(attributes: ['action' => '/shop/configuration:update', 'method' => 'get']);
					$h .= $form->hidden('id', $eShop['id']);
					$h .= $form->hidden('tab', 'mail');
					$h .= $form->inputGroup(
						$form->addon(s("Mode de règlement")).
						$form->select('paymentMethod', [
							'' => s("Direct avec le producteur"),
							\payment\MethodLib::ONLINE_CARD => s("Carte bancaire en ligne"),
							\payment\MethodLib::TRANSFER => s("Virement bancaire")
						], $eSaleExample['paymentMethod']->notEmpty() ? $eSaleExample['paymentMethod']['fqn'] : NULL, attributes: ['required' => TRUE]).
						$form->submit(s("Afficher"))
					);
				$h .= $form->close();
			}
		$h .= '</div>';

		$h .= '<br/>';

		$h .= OpenUi::getBlock($eShop, $cCustomize->offsetExists(Shop::CUSTOMIZE_OPEN) ? $cCustomize[Shop::CUSTOMIZE_OPEN] : new \mail\Customize());

		$h .= '<div style="'.($eShop['hasPoint'] ? '' : 'opacity: 0.33').'">';

			$h .= \main\DesignUi::getTitle('h3', s("Confirmation de commande livrée en point retrait"), '<a href="/mail/customize:create?structure='.$eShop['structure']['id'].'&type='.\mail\Customize::SHOP_CONFIRMED_PLACE.'&shop='.$eShop['id'].'" class="btn btn-outline-primary">'.s("Personnaliser l'e-mail").'</a>');

			$eSaleExample['shopPoint'] = $eSaleExample['shopPoints'][Point::PLACE];

			[$title, , $html] = new MailUi()->getSaleConfirmed($eSaleExample, $eSaleExample['cItem'], $eShop->isShared(), $cCustomize[\mail\Customize::SHOP_CONFIRMED_PLACE]['template'] ?? NULL);
			$h .= new \mail\CustomizeUi()->getMailExample($title, $html);

			$h .= \main\DesignUi::getTitle('h3', s("Confirmation de commande livrée à domicile"), '<a href="/mail/customize:create?structure='.$eShop['structure']['id'].'&type='.\mail\Customize::SHOP_CONFIRMED_HOME.'&shop='.$eShop['id'].'" class="btn btn-outline-primary">'.s("Personnaliser l'e-mail").'</a>');

			$eSaleExample['shopPoint'] = $eSaleExample['shopPoints'][Point::HOME];

			[$title, , $html] = new MailUi()->getSaleConfirmed($eSaleExample, $eSaleExample['cItem'], $eShop->isShared(), $cCustomize[\mail\Customize::SHOP_CONFIRMED_HOME]['template'] ?? NULL);
			$h .= new \mail\CustomizeUi()->getMailExample($title, $html);

		$h .= '</div>';
		$h .= '<div style="'.($eShop['hasPoint'] ? 'opacity: 0.33' : '').'">';

			$h .= \main\DesignUi::getTitle('h3', s("Confirmation de commande livrée lorsque le choix du mode de livraison est désactivé"), '<a href="/mail/customize:create?structure='.$eShop['structure']['id'].'&type='.\mail\Customize::SHOP_CONFIRMED_NONE.'&shop='.$eShop['id'].'" class="btn btn-outline-primary">'.s("Personnaliser l'e-mail").'</a>');

			$eSaleExample['shopPoint'] = new Point();

			[$title, , $html] = new MailUi()->getSaleConfirmed($eSaleExample, $eSaleExample['cItem'], $eShop->isShared(),$cCustomize[\mail\Customize::SHOP_CONFIRMED_NONE]['template'] ?? NULL);
			$h .= new \mail\CustomizeUi()->getMailExample($title, $html);

		$h .= '</div>';

		$h .= \main\DesignUi::getTitle('h3', s("Commande annulée"), '<div class="btn disabled">'.s("Non personnalisable").'</div>');

		[$title, , $html] = new MailUi()->getSaleCanceled($eSaleExample);
		$h .= new \mail\CustomizeUi()->getMailExample($title, $html);

		if($eSaleExample->isPaymentOnline()) {

			$h .= \main\DesignUi::getTitle('h3', s("Paiement par carte bancaire échoué"), '<div class="btn disabled">'.s("Non personnalisable").'</div>');

			[$title, , $html] = new MailUi()->getCardSaleFailed($eSaleExample, test: TRUE);
			$h .= new \mail\CustomizeUi()->getMailExample($title, $html);

		}

		return $h;

	}

	public static function getTypeDescriber(\structure\Structure $eStructure, string $for) {

		return function(\PropertyDescriber $d) use($eStructure, $for) {

			$d->values = $eStructure->conf()['hasVat'] ?
				[
					Shop::PRIVATE => s("Utiliser les prix particuliers").' <span class="util-annotation">'.s("/ affichage TTC sur la boutique").'</span>',
					Shop::PRO => s("Utiliser les prix professionnels").' <span class="util-annotation">'.s("/ affichage HT sur la boutique").'</span>',
				] :
				[
					Shop::PRIVATE => s("Utiliser les prix particuliers"),
					Shop::PRO => s("Utiliser les prix professionnels"),
				];

			if($for === 'update') {
				$d->after = \util\FormUi::info(s("Le changement de grille tarifaire sera pris en compte pour les prochaines ventes que vous créerez"));
			}

		};

	}

	public function getEmbedScript(Shop $eShop, string $mode) {

		return '<script type="text/javascript">(function() { const element = document.createElement("script"); element.src = "'.self::domain().'/embed-'.$mode.'.js?id='.$eShop['id'].'&target=otf-'.$mode.'-'.$eShop['id'].'"; document.getElementsByTagName("head")[0].appendChild(element); })()</script><div id="otf-'.$mode.'-'.$eShop['id'].'"></div>';

	}

	public function displayWebsiteLimited(Shop $eShop, Date $eDate, \structure\Structure $eStructure, \website\Website $eWebsite): string {

		\Asset::css('website', 'manage.css');

		$h = '<h2>'.s("Option 1").'</h2>';
		$h .= '<h3 style="text-transform: uppercase">'.s("Intégration simple").'</h3>';
		$h .= '<div class="util-block mb-3">';

		$h .= '<h3>'.s("Intégration").'</h3>';

		$h .= '<h4>'.s("Code à copier sur un site internet créé avec {siteName}").'</h4>';

		$h .= '<div class="website-code">';

			if($eWebsite->empty()) {

				$h .= '<p class="util-empty">'.s("Vous n'avez pas encore créé votre site internet avec {siteName} !").'</p>';

				$h .= '<a href="/website/manage?id='.$eStructure['id'].'" class="btn btn-primary">'.s("Créer mon site internet").'</a>';

			} else {

				$h .= '<dl class="util-presentation util-presentation-1">';
					$h .= '<dt>'.s("Site internet").'</dt>';
					$h .= '<dd>'.\website\WebsiteUi::link($eWebsite).'</dd>';
				$h .= '</dl>';

				$h .= '<br/>';

				$h .= '<code>@shop='.$eShop['id'].'</code>';

			}

		$h .= '</div>';

		$h .= '<h4>'.s("Code à copier sur un autre site internet").'</h4>';

		$h .= '<div class="website-code">';
			$h .= '<code>';
				$h .= encode($this->getEmbedScript($eShop, 'limited'));
			$h .= '</code>';
		$h .= '</div>';

		$h .= '<h3>'.s("Comportement").'</h3>';
		$h .= '<p>'.s("Un bloc contenant le nom de votre boutique et la date de la prochaine vente sera affiché sur votre site internet. Si une vente est ouverte, un lien pour commander en ligne sera affiché à votre client.").'</p>';

		$h .= '<h3>'.s("Rendu").'</h3>';

		if($eDate->notEmpty()) {

			$h .= '<div>';
				$h .= $this->getEmbedScript($eShop, 'limited');
			$h .= '</div>';

		} else {
			$h .= '<p>'.s("Créez une première vente pour visualiser le rendu.").'</p>';
		}

		$h .= '</div>';

		return $h;

	}

	public function displayWebsiteFull(Shop $eShop, Date $eDate, \structure\Structure $eStructure, \website\Website $eWebsite): string {

		\Asset::css('website', 'manage.css');

		$h = '<h2>'.s("Option 2").'</h2>';
		$h .= '<h3 style="text-transform: uppercase">'.s("Intégration complète").'</h3>';

		$h .= '<div class="util-block mb-3">';
			$h .= '<h3>'.s("Intégration").'</h3>';

			if($eShop['embedUrl'] === NULL) {

				$h .= '<p class="util-empty">'.s("Vous devez d'abord configurer l'intégration avant d'utiliser cette fonctionnalité.").'</p>';
				$h .= '<div>';
					$h .= '<a href="/shop/:updateEmbed?id='.$eShop['id'].'" class="btn btn-secondary">'.s("Configurer l'intégration").'</a>';
				$h .= '</div>';

			} else {

				$h .= '<dl class="util-presentation util-presentation-1">';
					$h .= '<dt>'.s("Site internet").'</dt>';
					$h .= '<dd>'.encode($eShop['embedUrl']).'</dd>';
					$h .= '<dt>'.s("Accès à cette boutique").'</dt>';
					$h .= '<dd>'.self::p('embedOnly')->values[$eShop['embedOnly']].'</dd>';
				$h .= '</dl>';

				$h .= '<div class="mt-1">';
					$h .= '<a href="/shop/:updateEmbed?id='.$eShop['id'].'" class="btn btn-secondary">'.s("Modifier l'intégration").'</a> ';
					$h .= '<a data-ajax="/shop/:doUpdateEmbed" post-id="'.$eShop['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Voulez-vous réellement supprimer cette intégration ?").'">'.s("Supprimer l'intégration").'</a>';
				$h .= '</div>';

				$h .= '<br/>';

				$h .= '<h4>'.s("Code à copier sur un site internet créé avec {siteName}").'</h4>';

				$h .= '<div class="website-code">';

					if($eWebsite->empty()) {

						$h .= '<p class="util-empty">'.s("Vous n'avez pas encore créé votre site internet avec {siteName} !").'</p>';

						$h .= '<a href="/website/manage?id='.$eStructure['id'].'" class="btn btn-primary">'.s("Créer mon site internet").'</a>';

					} else {

						$h .= '<dl class="util-presentation util-presentation-1">';
							$h .= '<dt>'.s("Site internet").'</dt>';
							$h .= '<dd>'.\website\WebsiteUi::link($eWebsite).'</dd>';
						$h .= '</dl>';

						$h .= '<br/>';

						$h .= '<code>@fullShop='.$eShop['id'].'</code>';

					}

				$h .= '</div>';

				$h .= '<h4>'.s("Code à copier sur un autre site internet").'</h4>';

				$h .= '<div class="website-code">';
					$h .= '<code>';
						$h .= encode($this->getEmbedScript($eShop, 'full'));
					$h .= '</code>';
				$h .= '</div>';

			}

			$h .= '<br/>';

			$h .= '<h3>'.s("Comportement").'</h3>';
			$h .= '<p>'.s("La page d'accueil de votre boutique sera pleinement visible sur votre site internet. Si le client s'engage dans un processus de vente, il sera redirigé vers {siteName} pour finaliser sa commande et sera invité à revenir vers votre site Internet si vous avez indiqué l'adresse la page sur laquelle vous allez faire l'intégration de cette boutique.").'</p>';

			$h .= '<h4>'.s("Les limites de cette intégration").'</h4>';
			$h .= '<ul>';
				$h .= '<li>'.s("À moins que votre client n'ait activé les cookies tiers, il ne verra pas sur votre site sa commande en cours ou les réductions auxquelles il a droit, mais celles-ci seront bien prises en compte sur la page de confirmation de commande.").'</li>';
				$h .= '<li>'.s("Cette intégration ne fonctionnera pas avec les boutiques dont l'accès a été limité à certains clients seulement.").'</li>';
				$h .= '<li>'.s("Cette intégration peut ne pas fonctionner si vous l'intégrez dans une iframe.").'</li>';
			$h .= '</ul>';

			$h .= '<br/>';

			$h .= '<h3>'.s("Rendu").'</h3>';

			if($eDate->notEmpty()) {

				$h .= '<div>';
					$h .= $this->getEmbedScript($eShop, 'full');
				$h .= '</div>';

			} else {
				$h .= '<p>'.s("Créez une première vente pour visualiser le rendu.").'</p>';
			}
		$h .= '</div>';

		return $h;

	}

	public function updateEmbed(Shop $eShop): \Panel {

		$form = new \util\FormUi();

		$h = \main\DesignUi::getCallout('info', s("Vous devez indiquer l'adresse du site internet sur lequel vous souhaitez intégrer votre boutique. C'est cette adresse qui sera utilisé par {siteName} pour rediriger vos clients sur votre site pendant le processus de prise de commande."));

		$h .= $form->openAjax('/shop/:doUpdateEmbed');

		$h .= $form->hidden('id', $eShop['id']);
		$h .= $form->dynamicGroups($eShop, ['embedUrl', 'embedOnly']);

		$h .= $form->group(
			content: $form->submit(s("Configurer"))
		);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-shop-embed',
			title: s("Configuration de l'intégration"),
			body: $h
		);

	}

	public function displayShare(Shop $eShop, array $summary): \Panel {

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eShop);

		if($summary['hasCatalogToShare'] === FALSE) {
			$h .= self::getShareCatalogMissing($eShop, $summary);
		}

		$consequences = [
			['icon' => 'people', 'text' => s("<b>Vos clients</b> commanderont à plusieurs producteurs en une fois, et chaque producteur préparera et facturera ses commandes.")]
		];

		if($summary['hasCatalogToShare'] and $summary['outCatalogOffers'] > 0) {
			$consequences[] = ['icon' => 'basket', 'text' => p("<b>Le produit choisi à la main</b> sera effacé, car une boutique collective ne vend que des catalogues.", "<b>Les {value} produits choisis à la main</b> seront effacés, car une boutique collective ne vend que des catalogues.", $summary['outCatalogOffers'], ['value' => \util\TextUi::number($summary['outCatalogOffers'])])];
		}

		if($eShop['hasPayment']) {
			$consequences[] = ['icon' => 'credit-card', 'text' => s("<b>Vos clients</b> ne choisiront plus leur mode de règlement en commandant. Chaque producteur appliquera à ses ventes le mode de règlement par défaut qu'il aura choisi.")];
		}

		$rest = [
			p("L'adresse, l'apparence, les modes de livraison, les clients et la date de vente de la boutique ne changent pas.", "L'adresse, l'apparence, les modes de livraison, les clients et les {value} dates de vente de la boutique ne changent pas.", $summary['dates']),
			s("Vous restez la seule structure à créer des dates de livraison et à paramétrer la boutique.")
		];

		if($summary['cCatalog']->notEmpty()) {
			$rest[] = p("Vos clients retrouvent les produits de votre catalogue {names}, associé à la boutique.", "Vos clients retrouvent les produits de vos catalogues {names}, associés à la boutique.", $summary['cCatalog']->count(), ['names' => self::getNames($summary['cCatalog']->getColumn('name'))]);
		}

		$h .= \main\DesignUi::getWeigh(
			'info',
			'people',
			s("Rendre la boutique collective"),
			s("D'autres producteurs vendront leurs produits sur cette boutique, à côté des vôtres."),
			$consequences,
			$rest,
			TRUE
		);

		$h .= '<p>'.s("Les décisions doivent se prendre à plusieurs ? <link>Créez plutôt un groupement de producteurs</link>.", ['link' => '<a href="/demarrer/groupement">']).'</p>';

		if($summary['hasCatalogToShare'] === FALSE) {
			$footer = NULL;
		} else if($summary['waitingCard'] > 0) {
			$footer = self::getWaitingCard($summary['waitingCard'], s("rendre la boutique collective"));
		} else {
			$footer = $form->submit(s("Rendre la boutique collective"), ['data-waiter' => s("Transformation en cours")]);
		}

		return new \Panel(
			id: 'panel-shop-share',
			title: s("Accueillir d'autres producteurs"),
			subTitle: encode($eShop['name']),
			dialogOpen: $form->openAjax('/shop/:doShare', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $footer
		);

	}

	/**
	 * Une boutique dont aucune livraison à venir ne tient de catalogue ne perdrait que des produits à
	 * devenir collective. Le panneau le dit à la place du bouton, et renvoie au geste qui la rend
	 * éligible.
	 */
	protected static function getShareCatalogMissing(Shop $eShop, array $summary): string {

		$h = '<div class="util-block-info">';
			$h .= '<h4>'.s("Associez d'abord un catalogue à cette boutique").'</h4>';
			$h .= '<p>'.p("Sa livraison à venir vend des produits choisis un par un, que la bascule effacerait sans rien mettre à la place : une boutique collective ne vend que les catalogues de ses producteurs.", "Ses {value} livraisons à venir vendent des produits choisis un par un, que la bascule effacerait sans rien mettre à la place : une boutique collective ne vend que les catalogues de ses producteurs.", $summary['dates'], ['value' => \util\TextUi::number($summary['dates'])]).'</p>';
			$h .= '<a href="/shop/range:create?structure='.$eShop['structure']['id'].'&shop='.$eShop['id'].'" class="btn btn-secondary">'.s("Associer un catalogue à cette boutique").'</a>';
		$h .= '</div>';

		return $h;

	}

	public function displayUnshare(Shop $eShop, array $summary): \Panel {

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eShop);

		$consequences = [];

		if($summary['producers'] > 0) {
			$consequences[] = ['icon' => 'people', 'text' => p("<b>Le producteur que vous accueillez</b> quittera la boutique, et ses produits avec lui.", "<b>Les {value} producteurs que vous accueillez</b> quitteront la boutique, et leurs produits avec eux.", $summary['producers'], ['value' => \util\TextUi::number($summary['producers'])])];
		}

		if($summary['emptied'] > 0) {
			$consequences[] = ['icon' => 'calendar-x', 'text' => p("<b>Une livraison à venir</b> n'aura plus aucun produit. Elle restera ouverte, et vous choisirez ce que vous y remettez.", "<b>{value} livraisons à venir</b> n'auront plus aucun produit. Elles resteront ouvertes, et vous choisirez ce que vous y remettez.", $summary['emptied'], ['value' => \util\TextUi::number($summary['emptied'])])];
		}

		if($summary['pending'] > 0) {
			$consequences[] = ['icon' => 'basket', 'text' => p("<b>La commande déjà passée chez ce producteur</b> restera dans sa livraison, hors de vos totaux.", "<b>Les {value} commandes déjà passées chez ces producteurs</b> resteront dans leurs livraisons, hors de vos totaux.", $summary['pending'], ['value' => \util\TextUi::number($summary['pending'])])];
		}

		$h .= \main\DesignUi::getWeigh(
			'warning',
			'person-dash',
			s("Revenir à une boutique personnelle"),
			NULL,
			$consequences,
			[
				s("Vos produits, vos clients, vos modes de livraison et vos dates de vente ne changent pas."),
				s("Les livraisons passées et les commandes qu'elles portent restent telles qu'elles ont eu lieu."),
				s("Le choix du mode de règlement reste désactivé, et se réactive dans les réglages de paiement de la boutique.")
			],
			TRUE
		);

		return new \Panel(
			id: 'panel-shop-unshare',
			title: s("Revenir à une boutique personnelle"),
			subTitle: encode($eShop['name']),
			dialogOpen: $form->openAjax('/shop/:doUnshare', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $summary['waitingCard'] > 0 ?
				self::getWaitingCard($summary['waitingCard'], s("revenir à une boutique personnelle")) :
				$form->submit(s("Revenir à une boutique personnelle"), ['data-waiter' => s("Transformation en cours")])
		);

	}

	protected static function getWaitingCard(int $waiting, string $action): string {

		return '<div class="util-block-info">'.p("<b>Une commande</b> de la boutique attend son paiement par carte. Vous pourrez {action} quand ce paiement sera réglé ou abandonné.", "<b>{value} commandes</b> de la boutique attendent leur paiement par carte. Vous pourrez {action} quand ces paiements seront réglés ou abandonnés.", $waiting, ['value' => \util\TextUi::number($waiting), 'action' => $action]).'</div>';

	}

	protected static function getNames(array $values): string {
		return implode(', ', array_map(fn($value) => '« '.encode($value).' »', $values));
	}

	public static function link(Shop $eShop, bool $newTab = FALSE): string {
		return '<a href="'.self::url($eShop).'" '.($newTab ? 'target="_blank"' : '').'>'.encode($eShop['name']).'</a>';
	}

	/**
	 * Toutes les adresses d'une boutique partent d'ici. Un autre hôte qui sert les boutiques donne la sienne pendant
	 * les requêtes qu'il sert, e-mail composé pendant la requête compris : le panier ne vit que sur l'origine où il a
	 * commencé. Un e-mail composé ailleurs, par la notification d'un prestataire de paiement par exemple, garde
	 * l'adresse du domaine des boutiques. Le lot 11 du chantier circuitscourts lève cette limite avant l'ouverture de
	 * l'hôte.
	 */
	public static function url(Shop $eShop, bool $showProtocol = TRUE): string {

		$eShop->expects(['fqn']);

		if(\structure\StructureSetting::hasCommercialisationApp()) {

			$urls = array_filter(self::notify('getUrl', $eShop, $showProtocol));

			if($urls) {
				return reset($urls);
			}

		}

		return self::domain($showProtocol).'/'.$eShop['fqn'];

	}

	/**
	 * La boutique est-elle servie par un autre hôte que le domaine des boutiques ?
	 */
	public static function isHosted(): bool {

		return (
			\structure\StructureSetting::hasCommercialisationApp() and
			in_array(TRUE, self::notify('isHosted'), TRUE)
		);

	}

	// Les offres que d'autres packages vendent sur la page de la boutique (`ShopLib::getPublicOffers()`)
	public function getPublicOffers(Shop $eShop, array $offers): string {

		// La page n'en demande pas sur une commande qu'on modifie, ni sur une boutique partagée
		if($offers === []) {
			return '';
		}

		return implode('', self::notify('getPublicOffersUi', $eShop, $offers));

	}

	/**
	 * La connexion que la boutique propose au client anonyme : celle de l'autre hôte qui la sert, la même que dans sa
	 * barre, ou celle du logiciel.
	 */
	public static function getLogInUrl(): string {

		if(\structure\StructureSetting::hasCommercialisationApp()) {

			$urls = array_filter(self::notify('getLogIn'));

			if($urls) {
				return reset($urls);
			}

		}

		return '/user/log:form';

	}

	/**
	 * L'icône d'onglet d'un autre hôte qui sert la boutique, ou NULL sur le domaine des boutiques.
	 */
	public static function getHostFavicon(): ?string {

		if(\structure\StructureSetting::hasCommercialisationApp()) {

			$favicons = array_filter(self::notify('getFavicon'));

			if($favicons) {
				return reset($favicons);
			}

		}

		return NULL;

	}

	/**
	 * L'adresse de la page sous un autre hôte qui sert la boutique, celle qu'on partage, ou NULL sur le domaine des
	 * boutiques.
	 */
	public static function getHostOgUrl(): ?string {

		if(\structure\StructureSetting::hasCommercialisationApp()) {

			$urls = array_filter(self::notify('getOgUrl'));

			if($urls) {
				return reset($urls);
			}

		}

		return NULL;

	}

	/**
	 * La barre entière d'un autre hôte qui sert la boutique, logotype compris, ou NULL sur le domaine des boutiques.
	 * Elle remplace celle du logiciel : le client reste chez la marque où il est arrivé.
	 */
	public static function getHostNav(bool $isLogged, \user\User $eUserOnline, \Collection $ccStructureUser): ?string {

		if(\structure\StructureSetting::hasCommercialisationApp()) {

			$navs = array_filter(self::notify('getNav', $isLogged, $eUserOnline, $ccStructureUser));

			if($navs) {
				return reset($navs);
			}

		}

		return NULL;

	}

	public static function domain(bool $showProtocol = TRUE): string {

		return $showProtocol ? match(LIME_ENV) {
			ENV_DEV => 'http://'.ShopSetting::$domain,
			ENV_PROD => SERVER('REQUEST_SCHEME', default: 'https').'://'.ShopSetting::$domain,
			// Ni la démo, ni le bac à sable, ni hier ne servent cet hôte : ses liens mènent à la page qui le dit, dont le « ? » absorbe la suite de l'adresse
			ENV_DEMO, ENV_SANDBOX, ENV_YESTERDAY => \Lime::getUrl().'/hors-demo?'
		} : ShopSetting::$domain;

	}

	public static function dateUrl(Shop $eShop, Date $eDate, ?string $page = NULL): string {
		return self::url($eShop).'/'.$eDate['id'].($page !== NULL ? '/'.$page : '');
	}

	public static function dateModifyUrl(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference, ?string $page = NULL): string {
		return self::dateUrl($eShop, $eDate, $page).self::getSalesQuery($eSaleReference);
	}

	public static function basketUrl(Shop $eShop, Date $eDate): string {
		return self::dateUrl($eShop, $eDate, 'panier');
	}

	public static function basketModifyUrl(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference): string {
		return self::basketUrl($eShop, $eDate).self::getSalesQuery($eSaleReference);
	}

	public static function paymentUrl(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference): string {
		return self::dateUrl($eShop, $eDate, 'paiement').self::getSalesQuery($eSaleReference);
	}

	// La saisie de la carte d'une commande collective (`SharedPaymentLib`)
	public static function sharedCardUrl(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference): string {
		return self::dateUrl($eShop, $eDate, 'carte').self::getSalesQuery($eSaleReference);
	}

	public static function confirmationUrl(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference): string {
		return self::dateUrl($eShop, $eDate, 'confirmation').self::getSalesQuery($eSaleReference);
	}

	public static function getSalesQuery(\selling\Sale $eSaleReference, string $prefix = '?'): string {
		if($eSaleReference->notEmpty()) {
			return $prefix.'reference='.urlencode(\shop\SaleLib::getReference($eSaleReference));
		} else {
			return '';
		}
	}

	public static function userUrl(Shop $eShop, Date $eDate, string $page): string {
		return self::dateUrl($eShop, $eDate, $page);
	}

	/**
	 * Ce que dit la pastille d'une boutique partagée : celle d'une AMAP se nomme comme l'AMAP, avec
	 * l'icône de son entrée de menu, les autres sont collectives. Le type se lit sur la structure et
	 * n'a pas de colonne, qui pourrait contredire la structure.
	 */
	public static function getSharedLabel(Shop $eShop): string {

		$eShop->expects(['structure' => ['type']]);

		if($eShop['structure']->isAmap()) {
			return \Asset::icon('people').' '.s("AMAP");
		}

		return \Asset::icon('people-fill').' '.s("Collective");

	}

	public static function adminUrl(\structure\Structure $eStructure, Shop $eShop, string $success = '', bool $welcome = FALSE): string {

		$query = array_filter([
			'success' => $success,
			'welcome' => $welcome ? 1 : NULL,
		], fn($value) => $value !== '' and $value !== NULL);

		return '/ferme/'.$eStructure['id'].'/boutique/'.$eShop['id'].(($query !== []) ? '?'.http_build_query($query) : '');

	}

	public static function producersUrl(\structure\Structure $eStructure, Shop $eShop): string {
		return self::adminUrl($eStructure, $eShop).'?tab=members';
	}

	public static function adminDateUrl(\structure\Structure $eStructure, Date $eDate, string $panel = ''): string {
		return '/ferme/'.$eStructure['id'].'/boutique/'.$eDate['shop']['id'].'?date='.$eDate['id'].(($panel !== '') ? '&panel='.$panel : '');
	}

	/**
	 * L'onglet Producteurs vit sur une livraison : une boutique qui n'en a aucune à venir ne peut
	 * renvoyer que sur son écran.
	 */
	public static function adminStructuresUrl(\structure\Structure $eStructure, Shop $eShop, Date $eDate, string $success = ''): string {

		$url = self::adminUrl($eStructure, $eShop, $success);

		if($eDate->notEmpty()) {
			$url .= (str_contains($url, '?') ? '&' : '?').'date='.$eDate['id'].'&panel='.Date::PANEL_STRUCTURES;
		}

		return $url;

	}

	/**
	 * Feuille de style du thème choisi par la structure.
	 *
	 * Le nom du fichier se déduit du fqn du thème : il n'y a pas de table de
	 * correspondance entre un identifiant et un nom de fichier à tenir à jour en
	 * parallèle de la base.
	 *
	 * L'identifiant venant de l'URL — prévisualisation depuis la barre de
	 * personnalisation — est résolu en amont, dans la page publique, qui ne
	 * remplace le thème de la boutique que si l'identifiant existe vraiment.
	 *
	 * Le fqn ne peut pas être vide en base, mais il peut manquer à la sélection
	 * selon la façon dont la boutique a été chargée : on retombe alors sur le
	 * thème par défaut plutôt que de demander une feuille inexistante.
	 */
	public static function getDesignFqn(Shop $eShop): string {

		$eDesign = $eShop['customDesign'];

		return ($eDesign->notEmpty() and $eDesign->offsetExists('fqn')) ? $eDesign['fqn'] : ShopSetting::DESIGN_DEFAULT_FQN;

	}

	/**
	 * Les thèmes qui ouvrent leur bandeau d'un bord à l'autre de l'écran.
	 *
	 * Désignés par leur fqn : c'est ce que porte le jeton du corps de page, et
	 * c'est stable quels que soient les identifiants en base.
	 */
	public static function getFullBannerDesigns(): array {

		return [
			'carnet',
			'contour',
			'epure',
			'futur',
			'halo',
			'kraft',
			'medaillon',
			'profil',
			'psychedelique',
			'reportage',
			'vintage',
		];

	}

	public static function getLogo(Shop $eShop, string $size, string $class = ''): string {

		$eShop->expects(['id', 'logo']);

		if($eShop['logo'] === NULL) {
			return '';
		}

		$ui = new ShopLogoUi();

		$class = 'shop-logo-view media-rectangle-view '.$class.' ';

		$format = $ui->convertToFormat($size);

		$style = 'background-image: url('.$ui->getUrlByElement($eShop, $format).');';

		return '<div class="'.$class.'" style="'.$ui->getSquareCss($size).'; '.$style.'"></div>';

	}

	/**
	 * Découpe le nom de la boutique en deux fragments, pour les thèmes qui
	 * traitent différemment le premier mot du titre et le reste. Sans ce
	 * découpage à l'affichage, un thème ne peut viser que le titre entier.
	 */
	public static function getTitleParts(string $name): string {

		$name = trim($name);
		$position = mb_strpos($name, ' ');

		if($position === FALSE) {
			return '<span class="shop-header-title-lead">'.encode($name).'</span>';
		}

		return '<span class="shop-header-title-lead">'.encode(mb_substr($name, 0, $position)).'</span> '.
			'<span class="shop-header-title-rest">'.encode(mb_substr($name, $position + 1)).'</span>';

	}

	public static function getBanner(Shop $eShop, string $width): string {

		$eShop->expects(['id', 'banner']);

		$ui = new ShopBannerUi();

		$style = '';

		if($eShop['banner'] !== NULL) {
			$style .= 'background-image: url('.$ui->getUrlByElement($eShop, 's').');';
		}

		return '<div class="media-banner-view" style="width: '.$width.'; max-width: 100%; height: auto; aspect-ratio: 3; '.$style.'"></div>';

	}

	public function getWidgetCollection(\Collection $cShop) {

		$h = '<div class="shop-widget-wrapper">';
		foreach($cShop as $eShop) {
			$eShop->expects(['date']);
			$h .= $this->getWidget($eShop, $eShop['date']);
		}
		$h .= '</div>';

		return $h;

	}

	public function getWidget(Shop $eShop, Date $eDate) {

		$h = '<div class="shop-widget">';
			$h .= '<div class="shop-widget-structure">';
				$h .= \structure\StructureUi::getRealLogo($eShop['structure'], '1.75rem').'';
				$h .= \structure\StructureUi::websiteLink($eShop['structure']);
			$h .= '</div>';
			$h .= '<h4>';
				$h .= ShopUi::link($eShop);
			$h .= '</h4>';
			$h .= $this->getDateHeader($eDate);
			if($eDate->acceptOrder()) {
				$h .= '<div class="shop-widget-order">';
					$h .= '<a href="'.ShopUi::url($eShop).'" class="btn btn-secondary">'.s("Commander en ligne").'</a>';
				$h .= '</div>';
			}
		$h .= '</div>';

		return $h;

	}

	public function getHeader(Shop $eShop, \Collection $cDate): string {

		$banner = ($eShop['banner'] !== NULL) ? new ShopBannerUi()->getUrlByElement($eShop, 'l') : NULL;

		$h = '';

		if($banner !== NULL) {
			$h .= '<div class="shop-banner" style="background-image: url('.$banner.')">';
		}

		$h .= '<div class="shop-header shop-header-'.($eShop['logo'] ? 'with' : 'without').'-logo">';

			if($eShop['logo']) {
				$h .= '<div class="shop-header-image">';
					$h .= self::getLogo($eShop, '8rem');
				$h .= '</div>';
			}

			$h .= '<div class="shop-header-content">';

				$h .= '<h1>'.self::getTitleParts($eShop['name']).'</h1>';

				if($eShop['embedOnly'] === FALSE) {

					if($eShop['description'] !== NULL) {
						$h .= '<div class="shop-header-description">';
							$h .= new \editor\EditorUi()->value($eShop['description']);
							if(substr_count($eShop['description'], '<p>') + substr_count($eShop['description'], '<ul>') > 1) {
								$h .= '<div class="shop-header-description-full-link">';
									$h .= '<a '.attr('onclick', 'this.parentElement.parentElement.classList.add("shop-header-description-full")').'>'.\Asset::icon('chevron-right').' '.s("Lire la suite").'</a>';
								$h .= '</div>';
							}
						$h .= '</div>';
					}

				}

				if($cDate->empty()) {

					$h .= '<div class="shop-header-flow">';

						if($eShop->assertWrite()) {
							$h .= '<div class="util-block-info">';
								$h .= '<p>';
									$h .= s("Votre boutique n'est pas encore ouverte car vous n'avez encore créé aucune livraison !");
								$h .= '</p>';
								$h .= '<a href="'.\Lime::getUrl().''.ShopUi::adminUrl($eShop['structure'], $eShop).'" class="btn btn-secondary">'.s("Configurer ma boutique").'</a>';
							$h .= '</div>';
						} else {
							$h .= \main\DesignUi::getCallout('info', s("Cette boutique n'est pas encore ouverte, revenez un peu plus tard !"));
						}
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		if($banner !== NULL) {
			$h .= '</div>';
		}

		return $h;

	}

	public function getDateHeader(Date $eDate, string $for = 'next', string $cssPrefix = 'shop'): string {

		if($eDate['deliveryDate'] === NULL) {
			$h = '<div>';
				$h .= new \shop\DateUi()->getOrderPeriod($eDate);
			$h .= '</div>';
		} else {

			$h = '<div class="'.$cssPrefix.'-header-date">';

				$h .= '<div class="'.$cssPrefix.'-header-block">';
					$h .= new \shop\DateUi()->getDeliveryPeriod($eDate, $for, $cssPrefix);
				$h .= '</div>';
				$h .= '<div class="'.$cssPrefix.'-header-block '.$cssPrefix.'-header-period">';
					$h .= '<div>'.new \shop\DateUi()->getOrderPeriod($eDate).'</div>';
				$h .= '</div>';

			$h .= '</div>';

		}

		return $h;

	}

	public function toggle(Shop $eShop) {

		// Éteinte par l'AMAP, la boutique ne sert plus ses adhérents, ouverte ou non : elle se dit fermée, sous la forme
		// de l'en-tête de la boutique (`HeaderUi::getShop()`), et se rallume dans les paramètres de l'AMAP.
		if($eShop['amapShop'] === FALSE) {
			return '<span class="btn btn-badge btn-sm btn-readonly badge badge-neutral badge-dot">'.s("Fermée").'</span>';
		}

		if($eShop->assertWrite()) {

			$switch = [
				'id' => 'shop-switch-'.$eShop['id'],
				'data-ajax' => $eShop->assertWrite() ? '/shop/:doUpdateStatus' : NULL,
				'post-id' => $eShop['id'],
				'post-status' => ($eShop['status'] === Shop::OPEN) ? Shop::CLOSED : Shop::OPEN
			];

			// Vue de la ferme d'un producteur, la boutique d'une AMAP se lirait comme sa seule part.
			if($eShop->isAmap() and $eShop['status'] === Shop::OPEN) {
				$switch['data-confirm'] = s("La boutique de l'AMAP sera fermée pour tous ses adhérents. Continuer ?");
			}

		} else {
			$switch = ['disabled' => TRUE];
		}

		return \util\TextUi::switch($switch, $eShop['status'] === Shop::OPEN, s("Ouverte"), s("Fermée"));

	}

	// La carte « Personnalisez l'apparence », sous le bloc du lien, ne paraît que lorsqu'elle sert (\main\CustomizeLib::getCard()).
	public function getAppearance(Shop $eShop): string {

		if($eShop['card'] === NULL) {
			return '';
		}

		$offer = fn() => encode(first(\structure\StructureUi::getObserverEntries('getFeatureOfferLinks', $eShop['structure'], \structure\Structure::FEATURE_DESIGN))['name']);

		[$title, $text] = match($eShop['card']['state']) {
			\main\CustomizeLib::NEW => [
				s("Personnalisez l'apparence de votre boutique"),
				s("20 thèmes, avec les couleurs et les polices de votre choix.")
			],
			\main\CustomizeLib::ENDING => [
				s("Personnalisez l'apparence de votre boutique"),
				s("Le {date}, à la fin de votre offre {offer}, votre boutique reprendra l'apparence de base. Vos produits et les textes que vous avez rédigés ne changent pas.", ['date' => \util\DateUi::numeric($eShop['card']['date'], \util\DateUi::DATE), 'offer' => $offer()])
			],
			\main\CustomizeLib::ENDED => [
				s("Votre boutique a repris l'apparence de base"),
				s("Seuls le thème, les couleurs et les polices ont changé. Vos réglages reviennent avec l'offre {offer}.", ['offer' => $offer()])
			],
		};

		return \main\CustomizeUi::getCard(
			self::url($eShop).'?customize=1',
			$title,
			self::getDesignStamp($eShop),
			$text,
			[$eShop['customBackground'], $eShop['customColor']]
		);

	}

	// Le cachet resserré de l'offre qui enregistre l'apparence, au bout de la carte et de l'entrée de la roue, quand la boutique ne la tient pas (ShopLib::holdsFeatureOffer()). Le titre de la carte espace ses enfants ; l'entrée de menu, du texte courant, détache le cachet du libellé par la marge d'usage.
	public static function getDesignStamp(Shop $eShop, bool $menu = FALSE): string {

		if($eShop['hasDesignOffer']) {
			return '';
		}

		$stamp = implode('', \structure\StructureUi::getObserverEntries('getFeatureStampEntries', \structure\Structure::FEATURE_DESIGN, TRUE));

		return $menu ? '<span class="ml-1">'.$stamp.'</span>' : $stamp;

	}

	public function getDetails(\structure\Structure $eStructure, Shop $eShop): string {

		$h = '<div class="util-block stick-xs mb-2">';

			if($eShop['shared']) {

				$h .= \Asset::icon('people-fill').'  ';
				$h .= match($eShop['structure']['type']) {
					\structure\Structure::PRODUCER, \structure\Structure::AMAP => s("Boutique administrée par {value}", '<b>'.encode($eShop['structure']['name']).'</b>'),
					\structure\Structure::SHOP => s("Boutique administrée par le groupement de producteurs {value}", '<b>'.encode($eShop['structure']['name']).'</b>')
				};

				$h .= '<hr/>';

			}

			$h .= '<dl class="util-presentation util-presentation-2">';

				$h .= '<dt>';
					$h .= s("Lien de la boutique");
				$h .= '</dt>';
				$h .= '<dd class="util-presentation-fill">';
					$h .= '<a href="'.ShopUi::url($eShop).'" id="shop-url">'.ShopUi::url($eShop).'</a>';
					$h .= ' <a class="btn btn-sm btn-outline-primary dropdown-toggle" data-dropdown="bottom-start">'.\Asset::icon('share').' '.s("Partager").'</a>';
					$h .= '<div class="dropdown-list">';
						$h .= \util\TextUi::copy('#shop-url', s("Lien copié"), s("Copier le lien"), 'dropdown-item', icon: FALSE);
						$h .= '<a href="'.ShopUi::adminUrl($eStructure, $eShop).'/qrcode" class="dropdown-item">'.s("Télécharger un QR code").'</a>';
					$h .= '</div>';
				$h .= '</dd>';

				$h .= '<dt style="align-self: center">';
					$h .= s("État de la boutique");
				$h .= '</dt>';
				$h .= '<dd>';
					$h .= $this->toggle($eShop);

					// Le reste des réglages de la boutique d'une AMAP vit dans ses paramètres, refusés à qui ne l'administre pas :
					// le même droit que celui d'écrire la boutique (`amap\Configuration::canRead()`, `Shop::canWrite()`).
					// Il passe par l'adresse de la roue, dont la redirection recharge la page entière : une navigation ajax de
					// l'écran de la ferme vers celui de l'AMAP garderait les feuilles de style de la ferme, dans un ordre où
					// `template-base.css` l'emporte et laisse ouverte la feuille « Plus » du téléphone.
					if($eShop->isAmap() and $eShop->assertWrite()) {
						$h .= ' <a href="/shop/configuration:update?id='.$eShop['id'].'" class="btn btn-sm btn-outline-primary">'.s("Régler dans les paramètres de l'AMAP").'</a>';
					}

				$h .= '</dd>';

				$h .= '<dt>';
					$h .= s("Grille tarifaire");
				$h .= '</dt>';
				$h .= '<dd>';
					$h .= ShopUi::p('type')->values[$eShop['type']];
				$h .= '</dd>';

				if($eShop['shared'] === FALSE) {

					$h .= '<dt>';
						$h .= s("Modes de règlement");
					$h .= '</dt>';
					$h .= '<dd>';

						if($eShop['hasPayment']) {

							$modes = [];

							if($eShop['paymentOffline']) {
								$modes[] = s("En direct");
							}

							if($eShop['paymentTransfer']) {
								$modes[] = s("Virement bancaire");
							}

							if($eShop['paymentWallet']) {
								$modes[] = s("Cagnotte");
							}

							if($eShop['paymentCard']) {
								$modes[] = match($eShop['cardPartner']) {
									\payment\Configuration::STRIPE => \Asset::icon('stripe').' '.s("Stripe"),
									\payment\Configuration::SUMUP => \payment\PartnerUi::getLogo(\payment\Link::SUMUP).' '.s("SumUp"),
									NULL => s("Carte bancaire").' <span class="badge badge-danger badge-dot">'.s("Connexion perdue").'</span>'
								};
							}

							$h .= implode(' / ', $modes);

						}

					$h .= '</dd>';

				}

				if(
					$eShop['cCustomerLimit']->notEmpty() or
					$eShop['cGroupLimit']->notEmpty()
				) {

					$h .= '<dt>';
						$h .= s("Clients autorisés");
					$h .= '</dt>';
					$h .= '<dd>';
						$h .= new \selling\CustomerUi()->getRestrictions($eShop['cCustomerLimit'], $eShop['cGroupLimit']);
					$h .= '</dd>';

				}

				if(
					$eShop['structure']->is($eStructure) === FALSE and
					($eShop['limitCustomers'] !== [] or $eShop['limitGroups'] !== [])
				) {

					$h .= '<dt>';
						$h .= s("Clients autorisés");
					$h .= '</dt>';
					$h .= '<dd>';
						$h .= new \selling\CustomerUi()->getRestrictionsCount($eShop['limitCustomers'], $eShop['limitGroups']);
					$h .= '</dd>';

				}

			$h .= '</dl>';
		$h .= '</div>';

		return $h;
	}

	/**
	 * Le champ de recherche d'une boutique servant un catalogue, sur le modèle de
	 * `CustomerUi::query()`.
	 *
	 * `catalog` voyage dans le corps de la requête : la liste proposée dépend du catalogue de
	 * l'offre, pas de la structure connectée. C'est ce qui interdit de nommer ce champ `query()`
	 * comme son modèle, qui lui cherche dans toute la structure.
	 */
	public function queryByCatalog(\PropertyDescriber $d, bool $multiple = FALSE): void {

		$d->prepend = \Asset::icon('shop');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Tapez un nom de boutique");
		$d->multiple = $multiple;
		$d->wrapper = 'shop';

		$d->autocompleteUrl = '/shop/index:queryByCatalog';
		$d->autocompleteResults = fn(Shop $e) => self::getAutocomplete($e);

	}

	public static function getAutocomplete(Shop $eShop): array {

		return [
			'value' => $eShop['id'],
			'itemHtml' => encode($eShop['name']),
			'itemText' => $eShop['name']
		];

	}

	/**
	 * Le champ d'autorisation des boutiques, sous sa légende à la coche.
	 *
	 * Même forme que `CustomerUi::getLimitFields()`, dont il est le voisin immédiat dans la pile des
	 * limitations : deux champs qui se lisent l'un sous l'autre doivent se présenter pareil. Sans la
	 * grille à deux colonnes de la clientèle, qui n'a ici qu'un champ à ranger.
	 */
	public function getLimitFields(\util\FormUi $form, \Element $e): string {

		$h = '<fieldset>';
			$h .= '<legend>'.\Asset::icon('check-circle-fill').' '.s("Boutiques").'</legend>';
			$h .= $form->dynamicField($e, 'limitShops');
		$h .= '</fieldset>';

		return $h;

	}

	public function getRestrictions(\Collection $cShop, ?\Closure $encapsulate = NULL): string {

		if($cShop->empty()) {
			return '';
		}

		$list = implode(', ', $cShop->makeArray(fn(Shop $eShop) => encode($eShop['name'])));

		return $encapsulate ? $encapsulate($list) : $list;

	}

	/** Le champ d'interdiction des boutiques, sous sa légende à la croix. */
	public function getExcludeFields(\util\FormUi $form, \Element $e): string {

		$h = '<fieldset>';
			$h .= '<legend>'.\Asset::icon('x-circle-fill').' '.s("Boutiques").'</legend>';
			$h .= $form->dynamicField($e, 'excludeShops');
		$h .= '</fieldset>';

		return $h;

	}

	public static function getLimitAutocomplete(\PropertyDescriber $d): void {

		$d->autocompleteDefault = fn(\Element $e) => $e['cShopLimit'] ?? $e->expects(['cShopLimit']);
		$d->placeholder = s("Tapez un nom de boutique à autoriser");
		$d->autocompleteBody = function(\util\FormUi $form, \Element $e) {

			$e->expects(['catalog']);

			return ['catalog' => $e['catalog']['id']];

		};
		new ShopUi()->queryByCatalog($d, TRUE);
		$d->wrapper = 'limitShops';

	}

	public static function getExcludeAutocomplete(\PropertyDescriber $d): void {

		$d->autocompleteDefault = fn(\Element $e) => $e['cShopExclude'] ?? $e->expects(['cShopExclude']);
		$d->placeholder = s("Tapez un nom de boutique à interdire");
		$d->autocompleteBody = function(\util\FormUi $form, \Element $e) {

			$e->expects(['catalog']);

			return ['catalog' => $e['catalog']['id']];

		};
		new ShopUi()->queryByCatalog($d, TRUE);
		$d->wrapper = 'excludeShops';

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Shop::model()->describer($property, [
			'email' => s("Adresse e-mail de contact pour les clients"),
			'hasPoint' => s("Activer le choix du mode de livraison"),
			'description' => s("Description de la boutique"),
			'type' => s("Grille tarifaire"),
			'fqn' => s('Adresse internet'),
			'openingFrequencySeveral' => s("Permettre aux clients de passer plusieurs commandes par livraison"),
			'openingDelivery' => s("Modalités de livraison après la commande"),
			'name' => s("Nom de la boutique"),
			'logo' => s("Image de présentation"),
			'paymentCard' => s("Activer le choix du paiement en ligne par carte bancaire"),
			'paymentOffline' => s("Activer le choix du paiement en direct"),
			'paymentOfflineHow' => s("Modalités du paiement en direct"),
			'paymentTransfer' => s("Activer le choix du paiement par virement bancaire"),
			'paymentTransferHow' => s("Modalités du paiement par virement bancaire"),
			'paymentWallet' => s("Activer le choix du paiement avec la cagnotte"),
			'paymentMethod' => s("Mode de règlement"),
			'sharedGroup' => s("Groupage des produits sur la boutique"),
			'preserveCategory' => s("Ranger les produits par catégorie à l'affichage"),
			'customTabs' => fn($eShop) => $eShop->isShared() ?
					s("Proposer les rayons dans le menu de navigation de la boutique") :
					s("Proposer les catégories de produits dans le menu de navigation de la boutique"),
			'sharedExport' => s("Génération des étiquettes lors de l'export des ventes au format PDF"),
			'orderMin' => s("Montant minimal de commande"),
			'shipping' => s("Frais de livraison par commande"),
			'shippingUntil' => s("Montant minimal de commande au delà duquel les frais de livraison sont offerts"),
			'embedUrl' => s("Adresse de votre site internet"),
			'embedOnly' => s("Comment vos clients peuvent-ils accéder à votre boutique pour commander ?"),
			'terms' => s("Vos conditions générales de vente"),
			'termsField' => s("Demander à vos clients d'accepter explicitement les conditions générales de vente avec une case à cocher"),
			'anonymous' => s("Permettre à vos clients de commander sans avoir à créer de compte sur {siteName}"),
			'approximate' => s("Indiquer aux clients que le montant de leur commande affiché sur le site est approximatif s'il y a des produits qui nécessitent une pesée"),
			'outOfStock' => s("Afficher des produits en rupture de stock"),
			'datesNotOpen' => s("Livraisons dont la prise de commandes n'est pas encore ouverte"),
			'accurateStock' => s("Afficher les quantités disponibles des produits aux clients"),
			'productInput' => s("Choix des quantités par vos clients"),
			'comment' => s("Permettre à vos clients de laisser un commentaire lors d'une commande"),
			'commentCaption' => s("Instructions à communiquer à vos clients pour remplir le commentaire"),
			'customBackground' => s("Couleur d'arrière plan"),
			'customColor' => s("Couleur contrastante"),
			'customFont' => s("Police pour le texte"),
			'customTitleFont' => s("Police pour le titre principal des pages"),
			'customDisplay' => s("Disposition des produits"),
			'customDesign' => s("Thème graphique"),
			'banner' => s("Bandeau"),
			'emailNewSale' => fn($eShop) => $eShop->isShared() ? s("Envoyer à chaque producteur un e-mail à chaque nouvelle commande ou modification de commande d'un client") : s("Recevoir un e-mail à chaque nouvelle commande, modification de commande ou nouvel abonnement d'un de vos clients"),
			'emailEndDate' => fn($eShop) => $eShop->isShared() ? s("Envoyer à chaque producteur un e-mail de synthèse lorsque les prises de commande d'une livraison se terminent") : s("Recevoir un e-mail de synthèse lorsque les prises de commande d'une livraison se terminent"),
			'emailOpen' => s("Annoncer chaque semaine aux clients de la boutique les livraisons des sept jours qui suivent"),
			'emailOpenWeekday' => s("Jour d'envoi")
		]);

		switch($property) {

			case 'fqn':
				$d->field = function(\util\FormUi $form, Shop $eShop) use($d) {

					\Asset::css('shop', 'manage.css');
					\Asset::js('shop', 'manage.js');

					$auto = '<label>'.$form->inputCheckbox('fqnAuto', 1, [
							'checked' => TRUE,
							'onclick' => 'ShopManage.changeFqnAuto(this)',
						]).'&nbsp;'.s("Automatique ?").'</label>';
					$attributes = ['class' => 'disabled'];

					if($eShop->exists()) {
						$attributes['oninput'] = 'ShopManage.changeFqn(this)';
					}

						$h ='<div class="shop-write-fqn form-info-ancestor">';

							$h .= $form->inputGroup(
									$form->addon(ShopUi::domain().'/').
									$form->text('fqn', $eShop['fqn'] ?? '', $attributes)
								);
							$h .=	$auto;

						$h .= '</div>';

					return $h;
				};
				$d->after = fn(\util\FormUi $form, Shop $e) => \util\FormUi::info(s("Uniquement des chiffres, des lettres ou des tirets")).($e->exists() ? \main\DesignUi::getCallout('warning', s("Avec cette nouvelle adresse, les QR codes déjà diffusés ne mèneront plus à votre boutique."), 'shop-write-fqn-warning mt-1 mb-0 hide') : '');
				$d->labelAfter = \util\FormUi::info(s("Nous vous recommandons de ne pas modifier l'adresse internet de votre boutique dès lors que vous l'avez communiquée publiquement afin d'éviter de perturber votre clientèle."));
				break;

			case 'hasPoint' :
				$d->field = 'yesNo';

				$label = s("Choisissez si vos clients doivent choisir explicitement un mode de livraison sur votre boutique, parmi ceux que vous avez définis. Si vous désactivez ce choix, vous simplifiez l'interface de commande en ligne mais vous devez communiquer l'information directement à vos clients.");

				$d->label .= \util\FormUi::info($label);
				break;

			case 'description' :

				$label = s("Nous vous recommandons de préciser dans la description :");
				$label .= '<ul class="mt-1">';
					$label .= '<li>'.s("une présentation de votre activité").'</li>';
					$label .= '<li>'.s("les modalités pour récupérer les commandes").'</li>';
					$label .= '<li>'.s("les modes de règlements autorisés").'</li>';
				$label .= '</ul>';
				$label .= '<p>'.s("Seul le premier paragraphe sera visible immédiatement sur les petits écrans.").'</p>';

				$d->label .= \util\FormUi::info($label);
				break;

			case 'hasPayment' :
				$d->field = 'switch';
				$d->attributes += [
					'onchange' => 'Product.changeType(input, "'.$property.'")'
				];
				$d->attributes = [
					'labelOn' => s("Activé"),
					'labelOff' => s("Désactivé"),
				];
				break;

			case 'type' :
				$d->values = [
					Shop::PRO => s("Professionnels"),
					Shop::PRIVATE => s("Particuliers")
				];
				break;

			case 'email' :
				$d->placeholder = fn(Shop $eShop) => $eShop['shared'] ? '' : $eShop['structure']['legalEmail'];
				$d->after = fn(\util\FormUi $form, Shop $eShop) => \util\FormUi::info(
					$eShop['shared'] ?
						s("Cette adresse e-mail est utilisée comme expéditeur des e-mails envoyés aux clients pour les confirmations de commande, choisissez de préférence une adresse e-mail commune à tous les producteurs.") :
						s("Cette adresse e-mail est utilisée comme expéditeur des e-mails envoyés aux clients pour les confirmations de commande.")
				);
				break;

			case 'openingFrequencySeveral':
				$d->field = 'yesNo';
				$d->after = \util\FormUi::info(s("Cette option n'est pas recommandée car elle peut aboutir à des commandes multiples par erreur chez des clients peu à l'aise avec les outils informatiques."));
				break;

			case 'openingDelivery' :

				$label = '<p>'.s("Les modalités de livraison seront indiquées aux clients au moment de la prise de commande.").'</p>';

				$d->label .= \util\FormUi::info($label);
				break;

			case 'paymentCard':
			case 'paymentOffline' :
			case 'paymentTransfer' :
			case 'paymentWallet' :
				$d->field = 'yesNo';
				$d->attributes = function(\util\FormUi $form, Shop $eShop) use($property) {

					$eShop->expects(['hasCardPartner']);

					$attributes = [];

					// La carte d'une boutique collective est encaissée pour chaque producteur, pas par le prestataire de la structure
					if(
						$property === 'paymentCard' and
						$eShop->isPersonal()
					) {

						$eShop->expects(['hasStripe', 'isSumupReconnect', 'cardPartner']);

						if($eShop['hasCardPartner'] === FALSE) {
							$attributes['disabled'] = 'disabled';
						}

						// Le prestataire de la structure se nomme sur le oui, et SumUp seul à reconnecter aussi : c'est lui qui encaissera
						if(
							$eShop['cardPartner'] === \payment\Configuration::SUMUP or
							($eShop['hasStripe'] === FALSE and $eShop['isSumupReconnect'])
						) {
							$attributes['yes'] = s("oui, avec {icon} SumUp", ['icon' => \payment\PartnerUi::getLogo(\payment\Link::SUMUP)]);
						} else if($eShop['cardPartner'] === \payment\Configuration::STRIPE) {
							$attributes['yes'] = s("oui, avec {icon} Stripe", ['icon' => \Asset::icon('stripe')]);
						}

					}

					// Activée seulement avec tous les producteurs reliés, la carte se désactive toujours
					if(
						$property === 'paymentCard' and
						$eShop->acceptSharedCard()
					) {

						$eShop->expects(['isSharedCardLinked']);

						$attributes['yes'] = s("oui, avec {icon} Stripe", ['icon' => \Asset::icon('stripe')]);

						$isLocked = (
							$eShop['isSharedCardLinked'] === FALSE and
							$eShop['paymentCard'] === FALSE
						);

						$attributes['callbackRadioAttributes'] = fn(array $option) => ($isLocked and $option['value'] === 1) ? ['disabled' => 'disabled'] : [];

						return $attributes;

					}

					$attributes['callbackRadioAttributes'] = function() {
						return [
							'onclick' => 'ShopManage.updatePayment(this)'
						];
					};

					return $attributes;

				};

				// Au clic sur « oui », ShopManage.updatePayment() montre le message et repasse à « non »
				if($property === 'paymentCard') {
					$d->after = function(\util\FormUi $form, Shop $eShop) {

						// Une boutique sans producteur le dit déjà au-dessus du champ
						if($eShop->acceptSharedCard()) {
							return $eShop['cShare']->empty() ? '' : \util\FormUi::info(self::getSharedCardInfo($eShop));
						}

						$eShop->expects(['isCardPartnerNone']);

						return $eShop['isCardPartnerNone'] ? \util\FormUi::info(self::getCardPartnerNone($eShop['structure']), 'hide', 'shop-card-partner-none') : '';

					};
				}
				break;

			case 'paymentOfflineHow' :
				$d->placeholder = s("Ex. : Règlement en espèces ou par chèque au moment du retrait des commandes.");
				$d->after = \util\FormUi::info(s("Indiquez ici comment vous pouvez être payé par vos clients s'ils choisissent de régler leurs commandes en direct avec vous.<br/>Si vous n'autorisez que le paiement en direct sur cette boutique, nous vous suggérons de <link>désactiver la page de choix du mode de règlement</link> pour simplifier l'interface pour vos clients.", ['link' => '<a href="'.LIME_REQUEST.'#shop-payment-disabled">']));
				break;

			case 'paymentTransferHow' :
				$d->placeholder = s("Ex. : Règlement des commandes par virement bancaire chaque début de mois à réception de facture.");
				$d->after = \util\FormUi::info(s("Indiquez ici comment vous comptez facturer vos clients pour qu'ils vous règlent par virement."));
				break;

			case 'paymentMethod' :
				$d->values = fn(Shop $e) => $e['cPaymentMethod'] ?? $e->expects(['cPaymentMethod']);
				$d->placeholder = s("Non défini");
				break;

			case 'orderMin' :
				$d->unit = '€ '.\selling\CustomerUi::getTaxes(\selling\Customer::PRIVATE);
				$d->after = \util\FormUi::info(s("Les clients ne peuvent pas valider leur commande tant que ce minimum n'est pas atteint."));
				break;

			case 'shipping' :
				$d->unit = '€ '.\selling\CustomerUi::getTaxes(\selling\Customer::PRIVATE);
				break;

			case 'shippingUntil' :
				$d->unit = '€ '.\selling\CustomerUi::getTaxes(\selling\Customer::PRIVATE);
				$d->after = \util\FormUi::info(s("Les frais de livraison ne sont pas facturés si la commande des clients excède ce montant."));
				break;

			case 'anonymous' :
				$d->field = 'yesNo';
				$d->after = \util\FormUi::info(s("Si vous choisissez cette option, la prise de commande sera plus simple mais vos clients qui choisissent de ne pas créer de compte sur {siteName} ne pourront pas modifier ni consulter l'historique de leurs commandes."));
				break;

			case 'termsField' :
				$d->field = 'yesNo';
				break;

			case 'outOfStock' :
				$d->values = [
					Shop::SHOW => s("Montrer ces produits aux clients assortis d'une mention <i>Rupture de stock</i>"),
					Shop::HIDE => s("Cacher ces produits aux clients")
				];
				break;

			case 'datesNotOpen' :
				$d->values = [
					Shop::NEXT => s("Montrer seulement la prochaine à ouvrir"),
					Shop::ALL => s("Les montrer toutes"),
					Shop::HIDE => s("Ne pas les montrer")
				];
				break;

			case 'accurateStock' :
				$d->field = 'radio';
				$d->required = TRUE;
				$d->values = [
					TRUE => s("Oui"),
					FALSE => s("Non, afficher seulement une mention <i>Stock faible</i> quand la disponibilité est inférieure à {value}", \product\ProductSetting::STOCK_LOW)
				];
				break;

			case 'productInput' :
				$d->values = [
					Shop::PLUS_MINUS => s("Uniquement par {plus} et {minus}", ['plus' => ' <span class="btn btn-xs btn-outline-primary">'.\Asset::icon('plus').'</span> ', 'minus' => ' <span class="btn btn-xs btn-outline-primary">'.\Asset::icon('dash').'</span>']),
					Shop::TEXT => s("Laisser les clients saisir les quantités")
				];
				$d->after = \util\FormUi::info(s("Les erreurs de saisie sont plus fréquentes si vous laissez les clients saisir les quantités. Nous ne recommandons cette option que pour les boutiques destinées à vos clients professionnels."));
				break;

			case 'approximate' :
				$d->field = fn(\util\FormUi $form, Shop $e, string $field) => ($e->isCardProposed() or $e['paymentWallet']) ? \main\DesignUi::getCallout('info', s("Ce paramètre est configurable uniquement si vous avez désactivé le paiement par carte bancaire et avec la cagnotte sur votre boutique.")) : $form->yesNo($field, $e['approximate']);
				$d->after = fn(\util\FormUi $form, Shop $e) => ($e->isCardProposed() or $e['paymentWallet']) ? '' : \util\FormUi::info(s("Les clients seront informés que le montant que vous leur facturerez sera probablement différent de celui affiché sur la boutique si des produits nécessitent une pesée, c'est-à-dire dont l'unité de vente est le kg ou le gramme."));
				break;

			case 'limitCustomers' :
				\selling\CustomerUi::getLimitAutocomplete($d, FALSE);
				break;

			case 'limitGroups' :
				\selling\CustomerGroupUi::getLimitAutocomplete($d, TRUE);
				break;

			case 'customFont':
				$d->field = 'select';
				$d->placeholder = s("Par défaut");
				$d->values = \main\CustomizeUi::CUSTOM_FONTS;
				break;

			case 'customBackground':
				$d->placeholder = s("Par défaut");
				break;

			case 'customColor':
				$d->placeholder = s("Par défaut");
				break;

			case 'customTitleFont':
				$d->field = 'select';
				$d->placeholder = s("Par défaut");
				$d->values = \main\CustomizeUi::CUSTOM_TITLE_FONTS;
				break;

			case 'customDisplay':
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = [
					Shop::GRID => s("Grille adaptée à la largeur de l'écran"),
					Shop::LINE => s("Une ligne par produit"),
				];
				break;

			case 'customDesign':
				// Le catalogue vit en base : un thème s'ajoute ou se retire sans
				// toucher au code. La collection est props-drillée par la page,
				// comme pour les sites internet.
				$d->values = fn(Shop $e) => $e['cDesign'] ?? $e->expects(['cDesign']);
				$d->required = TRUE;
				break;

			case 'embedUrl':
				$d->required = TRUE;
				$d->placeholder = 'https://www.lesitedemaferme.fr/';
				break;

			case 'embedOnly':
				$d->field = 'radio';
				$d->values = [
					TRUE => s("Uniquement depuis votre site internet"),
					FALSE => s("Depuis votre site internet et depuis {siteName}")
				];
				$d->required = TRUE;
				break;

			case 'preserveCategory' :
				$d->field = 'yesNo';
				break;

			case 'customTabs' :
				$d->field = 'yesNo';
				break;

			case 'sharedGroup':
				$d->values = [
					Shop::STRUCTURE => s("Grouper par producteur"),
					Shop::DEPARTMENT => s("Grouper par rayon"),
					Shop::PRODUCT => s("Ne pas grouper les produits")
				];
				$d->field = 'select';
				$d->required = TRUE;
				break;

			case 'sharedExport' :
				$d->values = [
					Shop::SALE => s("Dissocier les achats d'un client sur une étiquette par producteur"),
					Shop::CUSTOMER => s("Grouper les achats d'un client sur une même étiquette")
				];
				$d->field = 'select';
				$d->required = TRUE;
				break;

			case 'comment' :
			case 'emailNewSale' :
			case 'emailEndDate' :
			case 'emailOpen' :
				$d->field = 'yesNo';
				break;

			// Le jour et l'heure dans un seul groupe, nommé pour les deux : un refus sur l'un ou l'autre se
			// pose sur lui
			case 'emailOpenWeekday' :
				$d->wrapper = 'emailOpenWeekday emailOpenTime';
				$d->field = fn(\util\FormUi $form, Shop $eShop) => OpenUi::getWeekdayField($form, $eShop);
				break;

			case 'commentCaption' :
				$d->placeholder = s("Tapez vos instructions...");
				break;

		}

		return $d;

	}
}
?>
