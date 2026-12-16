<?php
/**
 * La liste d'attente d'un contrat complet. L'adhérent s'y inscrit depuis la carte du contrat dans
 * « Mes contrats », la quitte depuis sa carte d'attente, et refuse depuis elle la place qu'on lui
 * propose. Le producteur, le bureau ou le référent propose la place depuis l'onglet du contrat.
 */
new \amap\ContractWaitingPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\ContractWaiting', INPUT('id', '?int')))
	->getCreateElement(function($data) {

		$eContract = \amap\ProducerLib::readByElement('amap\\Contract', INPUT('contract', '?int'), actor: \amap\ProducerLib::ACTOR_CUSTOMER);

		if($eContract->empty()) {
			throw new NotExistsAction('amap\Contract #'.INPUT('contract'));
		}

		// L'adhérent est celui du compte connecté dans le collectif du contrat, jamais un client posté :
		// personne n'inscrit un autre que soi.
		$eCustomer = \selling\CustomerLib::getByUserAndStructure($data->eUserOnline, $eContract['producer']['amap'])->validate('canPublic', 'acceptAmapHome');

		return \amap\ContractWaitingLib::getNew($eContract, $eCustomer);

	})
	->doCreate(fn($data) => throw new ReloadAction('amap', 'ContractWaiting::created'))
	->write('doLeave', function($data) {

		\amap\ContractWaitingLib::leave($data->e);

		throw new ReloadAction('amap', 'ContractWaiting::left');

	}, validate: ['canWrite', 'acceptLeave'])
	->write('doOffer', function($data) {

		// L'état se pèse après le droit, une fois les places comptées : les compter est une requête,
		// que celui qui n'a pas le droit de proposer ne doit pas coûter.
		\amap\ContractWaitingLib::prepareOffer($data->e);

		$data->e->validate('acceptOffer');

		$fw = new \FailWatch();

		\amap\ContractWaitingLib::offer($data->e);

		$fw->validate();

		throw new ReloadAction('amap', 'ContractWaiting::offered');

	}, validate: ['canOffer'])
	->write('doDecline', function($data) {

		\amap\ContractWaitingLib::decline($data->e);

		throw new ReloadAction('amap', 'ContractWaiting::declined');

	}, validate: ['canWrite', 'acceptDecline']);
?>
