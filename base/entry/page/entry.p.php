<?php
/**
 * Les routes du champ de saisie : la lecture au fil de la frappe, l'écriture sur la ligne de
 * confirmation, et l'annulation d'une saisie depuis le lien « Annuler » de sa pastille. Chaque intention
 * dit son droit (`IntentionLib::canWrite()`), et la réponse vient de son écran (`IntentionUi`).
 *
 * L'écriture relit la phrase côté serveur : le client envoie ce qui a été tapé et choisi, jamais
 * l'état de la lecture, et rien ne s'écrit que la même lecture ne rende complet.
 */
new Page(function($data) {

	\user\ConnectionLib::checkLogged();

	$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate();

	// Le champ ne lit que les intentions que le membre peut écrire : sans aucune, rien ne se lit.
	if(\entry\EntryLib::getAllowed($data->eStructure) === []) {
		throw new NotAllowedAction();
	}

	\structure\StructureLib::connectDatabase($data->eStructure);

	// Les jetons posés, puis la frappe : la même phrase qu'un texte tapé d'un trait. La frappe garde
	// son espace finale, qui dit que le dernier mot est fini : elle se lit par une closure, le cast
	// `string` de `POST()` coupant les espaces (`cast()`, `framework/core/Function.php`).
	// Pendant qu'une description s'écrit (`describing`, HN-B60), la frappe est la description, et la phrase
	// que le champ a mise de côté pour la laisser s'écrire voyage à part (`phrase`).
	$describing = POST('describing', 'bool');
	$query = POST('query', fn($value) => is_string($value), '');
	$phrase = $describing ? POST('phrase', fn($value) => is_string($value), '') : $query;

	$data->text = mb_substr(POST('prefix').' '.$phrase, 0, \entry\EntrySetting::TEXT_MAX);
	// Sans frappe, le champ montre sa question au repos (`EntryUi::getEntry()`), que la liste n'a pas à redire.
	$data->typed = ($query !== '');

	$data->answers = [
		'cultivation' => POST('cultivation', '?int'),
		'all' => POST('all', 'bool'),
		'task' => POST('task', '?int'),
		'addCultivation' => POST('addCultivation', '?int'),
		'addNoSeries' => POST('addNoSeries', '?int'),
		// Les jetons des lignes portent l'objet qu'ils désignent, que leur libellé ne départage pas toujours : deux
		// objets peuvent porter le même nom (`IntentionUi::getLines()`).
		'lines' => array_values(array_map(intval(...), array_filter(explode(',', POST('lines')), ctype_digit(...)))),
		// Les premières lignes que leur jeton fige entières, validées (`EntryField.validate()`).
		'done' => POST('done', 'int'),
		// Les cases du pavé que la personne a changées, par position de ligne : le prix et le colisage, que la phrase
		// ne dit pas (`SaleIntentionLib::readKeypad()`).
		'keypad' => POST('keypad', 'array', []),
		'status' => POST('status', '?string'),
		'discount' => POST('discount', '?int'),
		'category' => POST('category', '?int'),
		// Les jours qu'un temps ajoute à celui de la phrase, un par jeton (`TimeIntentionLib::getDays()`).
		'days' => array_values(array_filter(explode(',', POST('days')), fn(string $day) => \Filter::check('date', $day))),
		// Les méthodes et le matériel d'une intervention, un jeton par puce, que `build()` borne à ceux de l'action.
		'methods' => array_values(array_map(intval(...), array_filter(explode(',', POST('methods')), ctype_digit(...)))),
		'tools' => array_values(array_map(intval(...), array_filter(explode(',', POST('tools')), ctype_digit(...)))),
		'description' => $describing ? $query : POST('description'),
		'describing' => $describing,
		// Les familles que la personne a touchées, dont les jetons disent alors le tout : sans elles, la coche garde
		// ce que l'intervention cochée porte déjà (`DoneIntentionLib::getDetailProperties()`). « Par » ouvert n'y
		// dit que de ne plus le replier (`TimeIntentionLib::resolveUser()`).
		'chosen' => array_values(array_intersect(explode(',', POST('chosen')), ['method', 'tool', 'description', 'user'])),
		// La personne dont le temps s'écrit, choisie en puce « Par » : `TimeIntentionLib::resolveUser()` ne la retient
		// que parmi celles qu'il propose.
		'user' => POST('user', '?int'),
		// L'objet de l'écriture précédente et son intention (`EntryField.reset()`), qui ne fait proposer sa suite que
		// tant que rien n'est tapé : la frappe dit déjà ce qu'elle cherche.
		'again' => $data->typed ? NULL : \entry\EntryLib::getAgainAnswer(POST('again')),
		// Le jour vient du jeton que l'écriture précédente a laissé.
		'dateKept' => POST('dateKept', 'bool'),
		// La case d'un jour de récolte poste sa série, son jour et son couple avec chaque lecture (`EntryUi::getHarvestCell()`).
		'cell' => \entry\EntryLib::getCell($data->eStructure, POST('cell', 'array', [])),
	];

	// Une case ne lit que la récolte : sans elle, le membre n'a rien à y écrire.
	if(
		$data->answers['cell'] !== NULL and
		array_key_exists('harvest', \entry\EntryLib::getAllowed($data->eStructure)) === FALSE
	) {
		throw new NotAllowedAction();
	}

	// L'accueil dit quels blocs il montre (`#entry-context`) : une écriture faite depuis le « + » sur son écran
	// redessine ceux qu'elle change (`HomeLib::getChange()`). Sur tout autre écran, elle ne redessine rien.
	$data->onHome = (POST('origin') === 'dashboard');
	$data->homeShown = $data->onHome ? array_filter(explode(',', POST('blocks'))) : [];

})
	->post('read', function($data) {

		$data->cElement = new Collection();
		$readings = [];
		$data->reading = \entry\EntryLib::read($data->eStructure, $data->text, $data->answers, $data->cElement, $readings);

		$data->search = \entry\EntryLib::search($data->eStructure, $data->text, $data->answers, $data->reading, $readings);

		// Une faute de frappe sur l'objet de l'intention prise : ses noms proches se proposent sous la liste vide.
		$cElementFound = \entry\EntryLib::findObjects($data->cElement, $data->reading['pending']);

		$data->cElementClose = (
			$data->reading['intention'] !== NULL and
			$data->reading['object']->empty() and
			$cElementFound->empty()
		) ? \entry\EntryLib::getShownClose(\entry\EntryLib::getIntentions()[$data->reading['intention']], $data->eStructure, $data->reading, \entry\EntryLib::findClose($data->cElement, $data->reading['pending'])) : new Collection();

		$data->cElement = $cElementFound;
		$data->intentions = \entry\EntryLib::findIntentions($data->eStructure, $data->reading['pending']);
		// La frappe d'une description n'est pas un mot de la phrase : rien ne la complète.
		$data->completion = $data->answers['describing'] ? NULL : \entry\EntryLib::getCompletion($data->text, $data->reading, $data->cElement);
		$data->hint = $data->answers['describing'] ? NULL : \entry\EntryLib::getHint($data->text, $data->reading);

		// Après la complétion, qui se calcule sur tous les objets trouvés : la liste bornée n'en montre qu'une
		// partie.
		if($data->reading['intention'] !== NULL) {
			$data->cElement = \entry\EntryLib::getIntentions()[$data->reading['intention']]::getShown($data->eStructure, $data->reading, $data->cElement);
		}

		// La pastille de semaine d'une série prend les couleurs des actions principales : seule une intention
		// qui écrit le planning en montre.
		$planning = ($data->reading['intention'] !== NULL and \entry\EntryLib::getIntentions()[$data->reading['intention']]::writesPlanning());

		$data->cAction = $planning ? \work\ActionLib::getMainByStructure($data->eStructure) : new Collection();

		$data->attach = ($data->reading['intention'] === NULL) ? NULL : \entry\EntryLib::getIntentions()[$data->reading['intention']]::getAttach($data->eStructure);

		// Le champ dit qu'il a la place de montrer le ticket de la phrase à côté de sa liste (`EntryCreate.choose()`).
		$data->receipt = POST('receipt', 'bool');

		// Le champ dit qu'il tient le pavé de l'article en cours (`EntryField.refresh()`).
		$data->pad = POST('pad', 'bool');

		// Le champ dit qu'un article rouvert ne s'y retire plus par sa croix, au téléphone, et lequel, par la valeur de
		// son jeton (`EntryField.refresh()`).
		$data->retyped = POST('retyped', '?int');

		throw new ViewAction($data);

	})
	->post('doWrite', function($data) {

		$data->reading = \entry\EntryLib::read($data->eStructure, $data->text, $data->answers);

		if($data->reading['outcome'] !== \entry\EntryLib::WRITE) {
			throw new FailAction('entry\Entry::text.incomplete');
		}

		/** @var class-string<\entry\IntentionLib> $intention */
		$intention = \entry\EntryLib::getIntentions()[$data->reading['intention']];

		\entry\EntryLib::write($data->eStructure, $data->reading);

		// Le jour de l'écriture reste pour la phrase suivante.
		$data->date = $intention::keepsDate() ? $intention::getKeptDate($data->reading) : NULL;

		$data->homeChange = $data->onHome ? \entry\HomeLib::getChange($data->eStructure, $data->reading['intention'], $data->homeShown) : NULL;

		throw new ViewAction($data);

	})
	->post('doCancel', function($data) {

		// La pastille poste l'intention qui annule et le jeton de son ticket (`IntentionLib::afterCommit()`).
		$data->intention = POST('intention');

		if(array_key_exists($data->intention, \entry\EntryLib::getAllowed($data->eStructure)) === FALSE) {
			throw new NotAllowedAction();
		}

		$data->cancellation = \entry\EntryLib::prepareCancel($data->eStructure, $data->intention, POST('ticket', '?string'));

		\entry\EntryLib::cancel($data->eStructure, $data->intention, $data->cancellation);

		$data->homeChange = $data->onHome ? \entry\HomeLib::getChange($data->eStructure, $data->intention, $data->homeShown) : NULL;

		throw new ViewAction($data);

	});
?>
