<?php
new \selling\CustomerPage()
	->read('/cagnotte/{id}', function($data) {

		$data->page = GET('page', 'int');
		$data->cWallet = \payment\WalletLib::getByCustomer($data->e, $data->page);

		throw new ViewAction($data);

	}, validate: ['canPublic', 'acceptPublicWallet'])
	->read('refill', function($data) {

		throw new ViewAction($data);

	}, validate: ['canPublic', 'acceptPublicWalletOnline'])
	->write('doRefill', function($data) {

		$amount = POST('amount', 'int');

		$eConfiguration = $data->e['structure']->conf(\selling\Configuration::class);

		if(
			$amount < $eConfiguration['walletOnlineMin'] or
			$amount > $eConfiguration['walletOnlineMax']
		) {
			throw new FailAction('payment\Wallet::onlineAmount.check');
		}

		$redirect = POST('redirect', '?string');

		if($redirect !== NULL and Lime::isSameSite($redirect) === FALSE) {
			$redirect = NULL;
		}

		// Le retour du paiement part tel quel dans un en-tête Location (SumUp) ou chez Stripe : un chemin se rend absolu
		// sur le site, sans quoi un caractère de contrôle que le navigateur retire (« /\t/hôte ») en ferait un autre hôte
		if($redirect !== NULL and str_starts_with($redirect, '/')) {
			$redirect = Lime::getHostUrl().$redirect;
		}

		$eLink = \payment\LinkLib::createForWallet($data->e, $amount, $redirect);

		throw new RedirectAction($eLink['url']);

	}, validate: ['canPublic', 'acceptPublicWalletOnline'])
	->write('doEnable', function($data) {

		$data->e->validate('acceptEnableWallet');

		// Depuis la caisse, la cagnotte s'active à zéro (décidé le 2026-11-13) : le panneau n'y propose pas de solde
		// initial, et un solde posté quand même ne compte pas. Le bureau ne le propose pas non plus à un client qui a
		// déjà un historique, que `WalletLib::enable()` rouvre à zéro.
		$eWallet = new \payment\Wallet([
			'customer' => $data->e,
			'source' => \payment\Wallet::INITIAL
		]);

		$fw = new FailWatch();

		if(
			POST('origin') === 'marketDevice' or
			post_exists('balance') === FALSE
		) {
			$eWallet['balance'] = 0.0;
		} else {
			$eWallet->build(['balance'], $_POST);
		}

		$fw->validate();

		\payment\WalletLib::enable($data->e, $eWallet['balance']);

		$fw->validate();

		throw new ReloadAction('payment', 'Wallet::enabled');

	})
	->write('doDisable', function($data) {

		$data->e->validate('acceptDisableWallet');

		$fw = new FailWatch();

		\payment\WalletLib::disable($data->e);

		$fw->validate();

		throw new ReloadAction('payment', 'Wallet::disabled');

	});

new \structure\StructurePage()
	->read('/cagnotte/{id}/crediter', function($data) {

		if(
			$data->e->conf(\selling\Configuration::class)['walletOnline'] === FALSE or
			\payment\LinkLib::getWalletPartner($data->e) === NULL
		) {
			throw new RedirectAction('/');
		}

		$data->eCustomer = \selling\CustomerLib::getByUserAndStructure($data->eUserOnline, $data->e);

		if(
			$data->eCustomer->empty() or
			$data->eCustomer->acceptWallet() === FALSE
		) {
			throw new RedirectAction('/?error=payment\Wallet::online.generic');
		}

		throw new TemporaryRedirectAction('/payment/wallet:refill?id='.$data->eCustomer['id']);

	});

new Page()
	->get('enable', function($data) {

		// Le droit de lire un client (`Customer::canRead()`), pas celui d'être membre.
		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate('canSelling');

		$data->eCustomer = get_exists('customer') ?
			\selling\CustomerLib::getById(GET('customer'))->validateProperty('structure', $data->eStructure) :
			new \selling\Customer([
				'structure' => $data->eStructure
			]);

		$data->origin = GET('origin');

		$data->allowBalance = (
			$data->eCustomer->exists() and
			$data->origin !== 'marketDevice' and
			\payment\WalletLib::existsByCustomer($data->eCustomer) === FALSE
		);

		throw new ViewAction($data);

	});

new \payment\WalletPage()
	->getCreateElement(function($data) {

		$eCustomer = \selling\CustomerLib::getById(INPUT('customer'))->validate('canWrite', 'acceptWallet');
		$source = INPUT('source', [\payment\Wallet::IN_MANUAL, \payment\Wallet::IN_GIFT_VOUCHER, \payment\Wallet::IN_PAYMENT, \payment\Wallet::OUT_MANUAL, \payment\Wallet::OUT_PAYMENT]);

		\structure\StructureLib::connectDatabase($eCustomer['structure']);

		return new \payment\Wallet([
			'customer' => $eCustomer,
			'structure' => $eCustomer['structure'],
			'source' => $source,
			'createdAt' => \Clock::datetime()
		]);

	})
	->create(function($data) {

		if($data->e->requireAccount()) {

			$data->e['accountNumber'] = \account\AccountLib::askByClass(match($data->e['source']) {
				\payment\Wallet::IN_MANUAL => \account\AccountSetting::CHARGES_OTHER_CLASS,
				\payment\Wallet::OUT_MANUAL => \account\AccountSetting::PRODUCT_OTHER_CLASS,
			});

		}

		if($data->e->requirePayment()) {
			\payment\PaymentPageLib::prepareWalletPayment($data->e);
		}

		throw new ViewAction($data);

	})
	->doCreate(fn() => throw new ReloadAction('payment', 'Wallet::created'))
	// Le crédit par un encaissement, envoyé au TPE au lieu d'être enregistré : rien n'est écrit dans la cagnotte avant
	// que le TPE ne confirme la carte (`TerminalLib::createByCustomer()`). Le montant et le commentaire passent les
	// gardes de l'enregistrement, et le prestataire rejuge le client sous son verrou
	->create(function($data) {

		if($data->e['source'] !== \payment\Wallet::IN_PAYMENT) {
			throw new NotExpectedAction('Wallet source '.$data->e['source']);
		}

		$fw = new FailWatch();

		$data->e->build(['amount', 'description'], $_POST);

		$fw->validate();

		$eElementCheckout = \payment\TerminalLib::createByCustomer($data->e['customer'], $data->e['amount'], $data->e['description']);

		$fw->validate();

		\payment\TerminalLib::respondByCustomer($data, $eElementCheckout);

	}, method: 'post', page: 'doCreateByTerminal');
?>
