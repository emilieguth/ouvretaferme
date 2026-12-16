<?php
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

	})
	->get('/ferme/{id}/campagnes', function($data) {

		$data->eStructure->validate('canCommunication');

		\structure\MemberLib::setView('viewMailingCategory', $data->eStructure, \structure\Member::CAMPAIGN);

		$data->page = GET('page', 'int');

		$data->counts = \mail\ContactLib::getMailingCounts($data->eStructure, \mail\ContactLib::countByStructure($data->eStructure));
		$data->nCampaign = $data->counts[\structure\Member::CAMPAIGN];
		$data->cCampaign = \selling\CampaignLib::getByStructure($data->eStructure, $data->page);

		\amap\CampaignLib::fillSources($data->cCampaign);

		// Une campagne partie montre ce qu'elle a envoyé, comme la semaine le compte (`countScheduled()`).
		foreach($data->cCampaign as $eCampaign) {
			$eCampaign['recipients'] = ($eCampaign['status'] === \selling\Campaign::SENT) ? \selling\CampaignLib::countSent($eCampaign) : $eCampaign['scheduled'];
		}

		$data->scheduledByWeek = [
			0 => \selling\CampaignLib::countScheduled($data->eStructure, \Clock::date()),
			1 => \selling\CampaignLib::countScheduled($data->eStructure, date('Y-m-d', \Clock::shift('NOW + 1 WEEK')))
		];

		$data->campaignLimit = $data->eStructure->getCampaignLimit();
		$data->contactLimit = $data->eStructure->getContactLimit();
		$data->limitOffers = \selling\CampaignLib::getLimitOffers($data->eStructure);

		$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'mailing-campaign-help');

		throw new DynamicAction($data);

	});

new \selling\CampaignPage()
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate();

		// La boutique, le groupe et la campagne copiée se lisent chez elle, le droit se jugeant ensuite sur la campagne : seul qui peut lire la structure la migre, comme `connectByIds()`
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: $data->eStructure->canRead());

		$eCampaign = new \selling\Campaign([
			'structure' => $data->eStructure,
			'source' => \selling\Campaign::INPUT('source', 'source', fn($value) => $value !== NULL ? throw new NotExpectedAction() : NULL),
			'sourceGroup' => new \selling\CustomerGroup(),
			'sourceShop' => new \shop\Shop(),
			'sourcePeriod' => NULL,
			'sourceContract' => NULL,
			'sourceDistribution' => NULL,
			'sourcePoint' => NULL,
			'attachment' => new \mail\Attachment()
		]);

		switch($eCampaign['source']) {

			case \selling\Campaign::SHOP :
				$eCampaign['sourceShop'] = \shop\ShopLib::getById(INPUT('sourceShop'))->validateShare($data->eStructure);
				break;

			case \selling\Campaign::GROUP :
				$eCampaign['sourceGroup'] = \selling\CustomerGroupLib::getById(INPUT('sourceGroup'))->validateProperty('structure', $data->eStructure);
				break;

			case \selling\Campaign::PERIOD :
				$eCampaign['sourcePeriod'] = \selling\Campaign::INPUT('sourcePeriod', 'sourcePeriod', fn() => throw new NotExpectedAction('Invalid value'));
				break;

			case \selling\Campaign::AMAP_CONTRACT :
				$eCampaign['sourceContract'] = \selling\Campaign::INPUT('sourceContract', 'sourceContract', fn() => throw new NotExpectedAction('Invalid value'));
				break;

			case \selling\Campaign::AMAP_DISTRIBUTION :
				$eCampaign['sourceDistribution'] = \selling\Campaign::INPUT('sourceDistribution', 'sourceDistribution', fn() => throw new NotExpectedAction('Invalid value'));
				break;

			case \selling\Campaign::AMAP_POINT :
				$eCampaign['sourcePoint'] = \selling\Campaign::INPUT('sourcePoint', 'sourcePoint', fn() => throw new NotExpectedAction('Invalid value'));
				break;

		}

		// Le contrat, la distribution ou le point d'une source de l'AMAP se vérifie chez elle.
		if(
			\selling\Campaign::isAmapSource($eCampaign['source']) and
			\amap\CampaignLib::acceptSource($eCampaign) === FALSE
		) {
			throw new NotExpectedAction('Invalid source');
		}

		if(get_exists('copy')) {

			$eCampaignCopy = \selling\CampaignLib::getById(GET('copy'))->validateProperty('structure', $data->eStructure);

			$eCampaign['subject'] = $eCampaignCopy['subject'];
			$eCampaign['content'] = $eCampaignCopy['content'];

			// Le fichier d'une campagne envoyée est supprimé après l'envoi. Celui d'une campagne programmée
			// se duplique quand la copie s'enregistre (`CampaignLib::create()`).
			if($eCampaignCopy['status'] === \selling\Campaign::CONFIRMED) {
				$eCampaign['attachment'] = $eCampaignCopy['attachment'];
			}

			// Une sélection copiée reprend ses destinataires, que `getContacts()` borne aux adhérents
			// actuels.
			if($eCampaign['source'] === \selling\Campaign::AMAP_SELECTION) {
				$eCampaign['selection'] = $eCampaignCopy['to'];
			}

		}

		return $eCampaign;

	})
	->create(function($data) {

		// Les adhérents cochés dans la liste de l'AMAP, lus après la garde de la création. Sans fiche,
		// la sélection est vide, et la page n'a personne à qui écrire.
		if(
			$data->e['source'] === \selling\Campaign::AMAP_SELECTION and
			get_exists('copy') === FALSE
		) {
			$data->e['selection'] = \amap\CampaignLib::getSelectedEmails($data->e['structure'], GET('ids', 'array'));
		}

		// Depuis une AMAP qu'elle livre sans en tenir le bureau, la structure écrit à ses clients
		// l'adresse du formulaire d'adhésion. Le rattachement se cherche parmi les siens, comme sur la
		// page de l'AMAP ; formulaire fermé depuis, la campagne s'ouvre vide.
		if(
			get_exists('copy') === FALSE and
			GET('amap', '?int') !== NULL
		) {

			$eProducer = \amap\ProducerLib::getMemorizedByProducer($data->e['structure'])->get(GET('amap', '?int'), new \amap\Producer());

			if(\amap\MembershipRequestLib::isOpenForProducer($eProducer) === TRUE) {
				$data->e['subject'] = mb_substr(\amap\MembershipRequestUi::getCampaignSubject($eProducer), 0, 100);
				$data->e['content'] = new \editor\XmlLib()->fromHtml(\amap\MembershipRequestUi::getCampaignContent($eProducer));
			}

		}

		// La page Permanences du bureau écrit aux adhérents le planning des prochaines dates
		// (`amap\DutyUi::urlSendPlanning()`) : un instantané, que le bureau relit et retouche avant
		// l'envoi. Sans permanences ou sans date qui porte un poste, la campagne s'ouvre vide.
		if(
			get_exists('copy') === FALSE and
			GET('planning', 'bool') and
			$data->e['source'] === \selling\Campaign::AMAP_MEMBER
		) {

			$eConfiguration = \amap\ConfigurationLib::readByStructure($data->eStructure);

			if($eConfiguration->hasFeature('duties')) {

				$cDistribution = \amap\DutyLib::getToSend(\amap\DutyLib::getPlanning(\amap\DistributionLib::getByAmap($data->eStructure)));

				if($cDistribution->notEmpty()) {
					$data->e['subject'] = mb_substr(\amap\DutyUi::getCampaignSubject($cDistribution), 0, 100);
					$data->e['content'] = new \editor\XmlLib()->fromHtml(\amap\DutyUi::getCampaignContent($data->eStructure, $eConfiguration, $cDistribution));
				}

			}

		}

		$data->e['cContact'] = \selling\CampaignLib::getContacts($data->e, withCustomer: TRUE);
		$data->e['cCampaignLast'] = \selling\CampaignLib::getLastByStructure($data->eStructure, $data->e['source']);
		$data->e['scheduledAt'] = get_exists('scheduledAt') ?
			max($data->e->getMinScheduledAt(), GET('scheduledAt', default: \Clock::datetime())) :
			$data->e->getMinFavoriteScheduledAt($data->eStructure);

		\amap\CampaignLib::fillSources(new Collection([$data->e]));
		\selling\CampaignLib::fillAttachment($data->e);

		if($data->e->isLimited()) {
			$data->e['alreadyScheduled'] = \selling\CampaignLib::countScheduled($data->eStructure, $data->e['scheduledAt']);
			$data->e['limit'] = $data->eStructure->getCampaignLimit();
		}

		throw new DynamicAction($data);

	})
	->doCreate(function($data) {
		throw new RedirectAction(\structure\StructureUi::urlCommunicationsCampaign($data->eStructure).'?success=selling\\Campaign::created');
	}, onKo: fn() => \selling\Campaign::fail('createError'));

new \structure\StructurePage()
	->read('createSelect', function($data) {

		\structure\StructureLib::connectDatabase($data->e);

		$data->cCustomerGroup = \selling\CustomerGroupLib::getByStructure($data->e);
		$data->ccShop = \shop\ShopLib::getList($data->e);
		$data->cCampaignSource = \selling\CampaignLib::getAmapSources($data->e);
		$data->remaining = $data->cCampaignSource->empty() ? 0 : $data->e->getCampaignLimit() - \selling\CampaignLib::countScheduled($data->e, \Clock::datetime());

		// L'invitation à adhérer à une AMAP suit le choix des destinataires jusqu'à la campagne.
		$data->eProducer = new \amap\Producer();

		if(GET('amap', '?int') !== NULL) {

			$eProducer = \amap\ProducerLib::getMemorizedByProducer($data->e)->get(GET('amap', '?int'), new \amap\Producer());

			if(\amap\MembershipRequestLib::isOpenForProducer($eProducer) === TRUE) {
				$data->eProducer = $eProducer;
			}

		}

		throw new ViewAction($data);

	}, validate: ['canCommunication'])
	->read('getLimits', function($data) {

		\structure\StructureLib::connectDatabase($data->e);

		$data->date = \selling\Campaign::POST('date', 'scheduledAt', fn() => throw new NotExpectedAction());
		$data->eCampaign = POST('campaign', 'selling\Campaign');

		$data->e['alreadyScheduled'] = \selling\CampaignLib::countScheduled($data->e, $data->date, $data->eCampaign);
		$data->e['limit'] = $data->e->getCampaignLimit();

		throw new ViewAction($data);

	}, method: 'post', validate: ['canCommunication'])
	/**
	 * Le fichier se téléverse dès qu'il est choisi, avant que la campagne existe : le formulaire de la
	 * campagne ne poste que son id. Une pièce jamais citée par une campagne enregistrée part au
	 * nettoyage (`mail\AttachmentLib::clean()`).
	 */
	->write('doUploadAttachment', function($data) {

		\structure\StructureLib::connectDatabase($data->e);

		$fw = new FailWatch();

		$data->eAttachment = \selling\CampaignLib::createAttachment($data->e, $_FILES['attachment'] ?? ['name' => '', 'error' => UPLOAD_ERR_NO_FILE]);

		$fw->validate();

		throw new ViewAction($data);

	}, validate: ['canCommunication']);

new \selling\CampaignPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Campaign::model(), [INPUT('id')]))
	->read('getEmailFields', function($data) {

		$data->e['cCampaignLast'] = \selling\CampaignLib::getLastByStructure($data->e['structure'], $data->e['source']);

		throw new ViewAction($data);

	})
	// L'ancienne adresse reste servie : l'e-mail d'ouverture des ventes d'une boutique la donnait au producteur.
	->read(['get', '/mail/campaign:get'], function($data) {

		$data->cEmail = $data->e['status'] === \selling\Campaign::SENT ?
			\mail\EmailLib::getByCampaign($data->e) :
			new Collection();

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		\selling\CampaignLib::fillAttachment($data->e);

		throw new DynamicAction($data);

	})
	/**
	 * Le fichier ne se sert que par sa campagne, et seulement tant qu'elle n'est pas partie : après
	 * l'envoi, il est supprimé.
	 */
	->read('downloadAttachment', function($data) {

		if(
			$data->e['status'] !== \selling\Campaign::CONFIRMED or
			$data->e['attachment']->empty()
		) {
			throw new NotExistsAction('Campaign attachment');
		}

		$eAttachment = \mail\AttachmentLib::getById($data->e['attachment']['id'], ['name', 'type', 'content']);

		if($eAttachment->empty()) {
			throw new NotExistsAction('Campaign attachment');
		}

		throw new DataAction($eAttachment['content'], $eAttachment['type'], $eAttachment['name']);

	})
	->write('doTest', function($data) {

		\selling\CampaignLib::sendOne($data->e['structure'], $data->e, $data->e['structure']['legalEmail'], test: TRUE);

		throw new ReloadAction('selling', $data->e['structure']->isAmap() ? 'Campaign::testAmap' : 'Campaign::test');

	})
	->doDelete(fn() => throw new ReloadAction())
	->update(function($data) {

		$data->e['cContact'] = \mail\ContactLib::getByEmails($data->e['structure'], $data->e['to'], withCustomer: TRUE);

		\selling\CampaignLib::fillAttachment($data->e);

		if($data->e->isLimited()) {
			$data->e['alreadyScheduled'] = \selling\CampaignLib::countScheduled($data->e['structure'], $data->e['scheduledAt'], $data->e);
			$data->e['limit'] = $data->e['structure']->getCampaignLimit();
		}

		throw new ViewAction($data);

	})
	->doUpdate(fn() => throw new ReloadAction('selling', 'Campaign::updated'));
?>
