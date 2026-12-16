<?php
/**
 * Les comptes de tiers (bout 21 de l'étude de l'engagement) : la liste, ou les écritures du tiers que
 * l'adresse désigne. La première page ne fait que lire ; la seconde porte les deux gestes de la vue
 * d'un tiers, lettrer et délettrer (bout 22), sous le droit d'écrire en comptabilité.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	// Le menu de la balance ne propose l'écran que là, cette garde refuse l'accès direct par l'adresse.
	if($data->eStructure['eFinancialYear']->acceptThirdPartyBalance() === FALSE) {
		throw new NotExistsAction();
	}

})
	->get('/@/journal/comptes-de-tiers', function($data) {

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		// Une valeur inventée dans l'adresse retombe sur le défaut, elle ne casse pas l'écran.
		$data->side = GET('side', [\journal\ThirdPartyBalanceLib::CUSTOMER, \journal\ThirdPartyBalanceLib::SUPPLIER], \journal\ThirdPartyBalanceLib::CUSTOMER);
		$data->viewSelected = GET('view', [\journal\ThirdPartyBalanceLib::VIEW_BALANCE, \journal\ThirdPartyBalanceLib::VIEW_AGED, \journal\ThirdPartyBalanceLib::VIEW_BOOK], \journal\ThirdPartyBalanceLib::VIEW_BALANCE);

		$data->situationDate = \journal\ThirdPartyBalanceLib::getSituationDate($eFinancialYear, GET('date', '?string'));
		$data->situationDefault = \journal\ThirdPartyBalanceLib::getSituationDate($eFinancialYear, NULL);
		$data->situationChoices = \journal\ThirdPartyBalanceLib::getSituationChoices($eFinancialYear);

		$data->rowsAll = \journal\ThirdPartyBalanceLib::getByFinancialYear(
			$eFinancialYear,
			$data->side,
			$data->situationDate,
			$data->viewSelected === \journal\ThirdPartyBalanceLib::VIEW_AGED
		);

		// Un tiers désigné qui n'existe pas à cette date, ou de ce côté, n'est pas retenu : l'écran
		// retombe sur la liste.
		$key = GET('thirdParty', '?string');

		if($key !== NULL and array_key_exists($key, $data->rowsAll) === FALSE) {
			$key = NULL;
		}

		$data->key = $key;
		$data->row = ($key === NULL) ? [] : $data->rowsAll[$key];

		$data->filters = [];

		if($data->situationDate !== $data->situationDefault) {
			$data->filters['date'] = $data->situationDate;
		}

		// Lettrer et délettrer ne se proposent qu'à la date par défaut, où toutes les écritures du tiers
		// sont sous les yeux, sur un exercice qui accepte encore d'être écrit, à qui a le droit d'écrire.
		$data->canLetter = (
			$data->situationDate === $data->situationDefault and
			$eFinancialYear->acceptAccountingWrite() and
			$data->eStructure->canManageAccounting()
		);

		$data->hasSettled = FALSE;
		$data->hasLettered = FALSE;
		$data->rows = [];
		$data->totals = [];
		$data->book = [];
		$data->books = [];
		$data->cCustomer = new Collection();

		if($data->row === [] and $data->viewSelected === \journal\ThirdPartyBalanceLib::VIEW_BOOK) {

			$books = \journal\ThirdPartyBalanceLib::getBooks($eFinancialYear, $data->side, $data->rowsAll, $data->situationDate, GET('lettered', 'bool'));

			$data->hasLettered = array_any($books, fn(array $book) => $book['hasLettered']);

			if(GET('lettered', 'bool') and $data->hasLettered) {
				$data->filters['lettered'] = '1';
			}

			$data->books = array_filter($books, fn(array $book) => $book['count'] > 0);
			$data->totals = \journal\ThirdPartyBalanceLib::getBooksTotals($data->side, $data->books);
			$data->count = count($data->books);

		} else if($data->row === []) {

			$data->hasSettled = (
				\journal\ThirdPartyBalanceLib::acceptSettled($data->viewSelected) and
				array_any($data->rowsAll, fn(array $row) => \journal\ThirdPartyBalanceLib::isSettled($row))
			);

			if(GET('settled', 'bool') and $data->hasSettled) {
				$data->filters['settled'] = '1';
			}

			$data->rows = \journal\ThirdPartyBalanceLib::applyFilters($data->rowsAll, array_key_exists('settled', $data->filters));
			$data->totals = \journal\ThirdPartyBalanceLib::getTotals($data->rows);
			$data->count = count($data->rows);

		} else {

			$data->book = \journal\ThirdPartyBalanceLib::getOperations($eFinancialYear, $data->side, $data->row, $data->situationDate, GET('lettered', 'bool'));

			$data->hasLettered = $data->book['hasLettered'];
			$data->count = $data->book['count'];

			if(GET('lettered', 'bool') and $data->hasLettered) {
				$data->filters['lettered'] = '1';
			}

			if($data->side === \journal\ThirdPartyBalanceLib::CUSTOMER) {
				$data->cCustomer = \journal\ThirdPartyBalanceLib::getCustomers([$data->row]);
			}

		}

		throw new ViewAction($data);

	});

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if(
		$data->eStructure->usesAccounting() === FALSE or
		$data->eStructure['eFinancialYear']->acceptThirdPartyBalance() === FALSE
	) {
		throw new NotExistsAction();
	}

	// Le tiers se relit côté serveur depuis sa clé, à la date par défaut : c'est la seule à laquelle
	// l'écran propose les deux gestes, et ses couples de compte et de tiers bornent ce qui peut être
	// lettré ou délettré, quoi que porte la requête.
	$eFinancialYear = $data->eStructure['eFinancialYear'];

	$data->side = POST('side', [\journal\ThirdPartyBalanceLib::CUSTOMER, \journal\ThirdPartyBalanceLib::SUPPLIER], \journal\ThirdPartyBalanceLib::CUSTOMER);
	$data->viewSelected = POST('view', [\journal\ThirdPartyBalanceLib::VIEW_BALANCE, \journal\ThirdPartyBalanceLib::VIEW_AGED, \journal\ThirdPartyBalanceLib::VIEW_BOOK], \journal\ThirdPartyBalanceLib::VIEW_BALANCE);

	$rows = \journal\ThirdPartyBalanceLib::getByFinancialYear(
		$eFinancialYear,
		$data->side,
		\journal\ThirdPartyBalanceLib::getSituationDate($eFinancialYear, NULL),
		FALSE
	);

	$data->key = POST('thirdParty');

	if(array_key_exists($data->key, $rows) === FALSE) {
		throw new NotExistsAction();
	}

	$data->row = $rows[$data->key];

})
	->post('/@/journal/comptes-de-tiers:doLetter', function($data) {

		$fw = new FailWatch();

		$ids = POST('ids', 'array');

		// La coupe d'un trop-perçu écrit la pièce en plusieurs fois avant la lettre. Tous les refus de
		// letter() tombent avant la première écriture : il n'y a rien à annuler, seulement à grouper.
		\journal\Operation::model()->beginTransaction();

		$lettering = \journal\LetteringLib::letter(
			$data->eStructure['eFinancialYear'],
			\journal\ThirdPartyBalanceLib::getOpenOperations($data->eStructure['eFinancialYear'], $data->row, $ids),
			$ids
		);

		\journal\Operation::model()->commit();

		$fw->validate();

		// Les écritures lettrées restent sous les yeux, avec leur lettre (arbitrage du 20/09/2026) : la
		// vue se rouvre avec les écritures lettrées, que la vue par défaut cache.
		$url = \journal\ThirdPartyBalanceUi::urlFiltered($data->eStructure, $data->side, $data->viewSelected, [
			'thirdParty' => $data->key,
			'lettered' => '1',
		]);

		throw new RedirectAction($url.'&success=journal\\Operation::'.(\journal\LetteringLib::isPartial($lettering) ? 'letteredPartially' : 'lettered'));

	})
	->post('/@/journal/comptes-de-tiers:doUnletter', function($data) {

		$fw = new FailWatch();

		$lettering = POST('lettering');

		\journal\LetteringLib::unletter(
			$data->eStructure['eFinancialYear'],
			\journal\ThirdPartyBalanceLib::getLetteredOperations($data->eStructure['eFinancialYear'], $data->row, $lettering),
			$lettering
		);

		$fw->validate();

		throw new ReloadAction('journal', 'Operation::unlettered');

	});
