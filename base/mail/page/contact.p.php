<?php
new Page(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('canCommunication');

		\structure\StructureLib::connectDatabase($data->eStructure);

	})
	->get('createCollection', fn($data) => throw new ViewAction($data))
	->post('doCreateCollection', function($data) {

		$eContactReference = new \mail\Contact([
			'structure' => $data->eStructure,
			'newsletter' => (bool)POST('newsletter')
		]);

		$cContact = new Collection();

		$emails = POST('emails') ? preg_split("/\r?\n+/", POST('emails')) : [];

		$fw = new \FailWatch();

		foreach($emails as $email) {

			$eContact = clone $eContactReference;
			$eContact->build(['email'], ['email' => $email], new \PropertyList('create'));


			$cContact[] = $eContact;

		}

		$fw->validate();

		if($cContact->empty()) {
			throw new FailAction('mail\Contact::email.empty');
		}

		\mail\Contact::model()->beginTransaction();

			foreach($cContact as $eContact) {

				\mail\ContactLib::create($eContact);

 			}

		\mail\Contact::model()->commit();

		throw new RedirectAction(
			$cContact->count() > 1 ?
				\structure\StructureUi::urlCommunicationsContact($data->eStructure).'?success=mail\\Contact::createdCollection' :
				\structure\StructureUi::urlCommunicationsContact($data->eStructure).'?success=mail\\Contact::created'
		);

	});

new \mail\ContactPage(fn($data) => \structure\StructureLib::connectByIds(\mail\Contact::model(), [INPUT('id')]))
	->doUpdateProperties('doUpdateActive', ['active'], fn($data) => throw new ViewAction($data))
	->doUpdateProperties('doUpdateNewsletter', ['newsletter'], fn($data) => throw new ViewAction($data))
	->doDelete(fn() => throw new ReloadAction());

new Page()
	->get('/optIn/{structure}/{checksum}', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate();

		if($data->eStructure->checkChecksum(GET('checksum')) === FALSE) {
			throw new NotExpectedAction();
		}

		// Le formulaire renvoie l'empreinte reçue, jamais getChecksum() : tant que l'ancienne est acceptée,
		// elle se calcule sans le secret, et la page donnerait alors la nouvelle à qui ne la connaît pas
		$data->checksum = GET('checksum');

		$data->consent = GET('consent', 'bool', TRUE);

		$data->input = GET('input', '?string');
		$data->email = \main\CryptLib::decrypt($data->input, 'mail');

		// Un lien abîmé retombe sur le formulaire du lien générique, où l'adresse se tape
		if($data->email === NULL) {
			$data->input = NULL;
		}

		throw new ViewAction($data);

	})
	->get('export', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('canCommunication');

		\structure\StructureLib::connectDatabase($data->eStructure);

		$search = \mail\ContactLib::getSearch($data->eStructure, $_GET);
		$search->set('export', TRUE);

		$data->cContact = \mail\ContactLib::getByStructure($data->eStructure, search: $search);

		throw new ViewAction($data);

	})
	->post('doUpdateOptInByEmail', function($data) {

		$eStructure = \structure\StructureLib::getById(POST('id'))->validate();

		// La page publique ne s'ouvre que sur son checksum : le POST le redemande, sinon n'importe qui
		// changerait les abonnements de n'importe quelle structure sans en avoir le lien
		if($eStructure->checkChecksum(POST('checksum')) === FALSE) {
			throw new NotExpectedAction();
		}

		// Le lien d'un mail désigne son destinataire par l'adresse chiffrée : c'est elle qui fait foi,
		// l'adresse en clair d'un formulaire se réécrit
		if(post_exists('input')) {

			$email = \main\CryptLib::decrypt(POST('input'), 'mail');

			if($email === NULL) {
				throw new NotExpectedAction();
			}

		} else {

			// Tapée sur une page publique, l'adresse crée le contact qui accepte : elle passe par le schéma
			$fw = new \FailWatch();

			$eContact = new \mail\Contact([
				'structure' => $eStructure,
			]);
			$eContact->build(['email'], $_POST, new \PropertyList('create'));

			$fw->validate();

			$email = $eContact['email'];

		}

		$data->consent = POST('consent', 'bool');

		// Ouverte sans migration, comme pour l'infolettre : la personne qui répond n'est pas membre de la structure
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		\mail\ContactLib::updateOptInByEmail($eStructure, $email, $data->consent);

		throw new ViewAction($data);

	})
	->get('updateOptIn', function($data) {

		\user\ConnectionLib::checkLogged();

		$data->cContact = \mail\ContactLib::getByUser($data->eUserOnline);

		throw new ViewAction($data);

	})
	->post('doUpdateOptIn', function($data) {

		\user\ConnectionLib::checkLogged();

		\mail\ContactLib::updateOptIn($data->eUserOnline, POST('structures', 'array'));

		throw new ReloadAction('selling', 'Customer::optInUpdated');

	})
	->post('doNewsletter', function($data) {

		if(\mail\MailSetting::NEWSLETTER_STRUCTURE === NULL) {
			throw new NotExistsAction();
		}

		$fw = new \FailWatch();

		$eStructure = \structure\StructureLib::getById(\mail\MailSetting::NEWSLETTER_STRUCTURE);

		$e = new \mail\Contact([
			'structure' => $eStructure,
		]);
		$e->build(['email'], $_POST, new \PropertyList('create'));

		$fw->validate();

		// Le contact s'écrit sous la structure qui envoie l'infolettre, ouverte sans migration : la personne qui s'inscrit
		// n'en est pas membre, comme le client d'une boutique (`shop/page/index.p.php`)
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		\mail\ContactLib::registerNewsletter($e);

		throw new ViewAction($data);

	})
	->post('query', function($data) {

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canCommunication');

		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->cContact = \mail\ContactLib::getFromQuery(POST('query'), $data->eStructure);

		$data->hasNew = post_exists('new');

		throw new \ViewAction($data);

	});
?>
