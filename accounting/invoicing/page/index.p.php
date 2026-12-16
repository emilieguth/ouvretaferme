<?php
new Page(function($data) {

		\structure\StructureLib::load($data);

		$data->eStructure->validate('canObserveAccounting');

	})
	->get(['/@/facturation-electronique/achats/', '/@/facturation-electronique/ventes/'], function($data) {

		$direction = match($data->__page['name']) {
			'/@/facturation-electronique/achats/' => \invoicing\Invoicing::IN,
			'/@/facturation-electronique/ventes/' => \invoicing\Invoicing::OUT,
		};

		$state = GET('state', '?string');

		$data->search = new Search([
			'direction' => $direction,
			'buyer' => \thirdParty\ThirdPartyLib::getById(GET('buyer')),
			'seller' => \thirdParty\ThirdPartyLib::getById(GET('seller')),
			'address' => GET('address', '?string'),
			'number' => GET('number', '?string'),
			'date' => GET('date', '?string'),
			'state' => in_array($state, \invoicing\InvoicingLib::getStates($direction), TRUE) ? $state : NULL,
		]);

		$data->page = GET('page', 'int');

		$data->synchronization = \invoicing\PlatformLib::getSynchronization();

		if($data->eStructure->conf(\structure\Feature::class)['hasPdp'] === FALSE) {
			throw new RedirectAction(\structure\StructureUi::urlInvoicingOnboarding($data->eStructure));
		}
		[$data->cInvoicing, $data->nInvoicing] = \invoicing\InvoicingLib::getAll($data->search, $data->page);

		// Le sens est celui de l'écran et non un filtre posé par l'utilisateur.
		// Le compte et non la page : une page au-delà de la dernière est vide sans que la structure le soit.
		$data->isInvoicingEmpty = ($data->nInvoicing === 0 and $data->search->empty(['direction']));

		\invoicing\InvoicingLib::fillSending($data->cInvoicing);
		\invoicing\InvoicingLib::fillPaymentMeans($data->cInvoicing);

		$data->address = \invoicing\PlatformLib::getDefaultAddress();
		$data->hasRefusedAddress = ($data->address === NULL and \invoicing\PlatformLib::hasRefusedAddress());
		$data->addressValues = \invoicing\PlatformLib::getAddressValues();
		$data->figures = \invoicing\InvoicingLib::getFigures($direction);
		$data->searchCriteria = \invoicing\InvoicingLib::getSearchCriteria($data->search->get('direction'));
		$data->nCashedWaitingConnection = ($direction === \invoicing\Invoicing::OUT) ? \invoicing\OutgoingEventLib::countCashedWaitingConnection() : 0;
		$data->nCashedRetrying = ($direction === \invoicing\Invoicing::OUT) ? \invoicing\OutgoingEventLib::countCashedRetrying() : 0;

		throw new ViewAction($data, ':'.$data->__page['name']);

	});

?>
