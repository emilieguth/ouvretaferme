<?php
/**
 * Poser une absence sur une date retenue, et l'annuler (G3). Les deux fiches de la souscription,
 * celle de l'adhérent et celle du producteur, ouvrent les mêmes panneaux depuis le jeton de la date,
 * et la pose aussi depuis le bouton au-dessus de la grille.
 *
 * ⚠️ `canAbsent()` et non `canUpdate()` dans chaque paire : le délai de prévenance est un droit, qui
 * pèse l'acteur, et `canWrite()` refuserait l'adhérent qui pose sur son propre contrat.
 */

/**
 * Ce que les deux panneaux de pose préparent, celui d'un jeton et celui du bouton : le compte des
 * absences et le sujet des phrases.
 */
$prepareAbsences = function($data, \amap\Subscription $eSubscription): void {

	// Le total signé, dates annulées comprises (R4), comme la fiche et comme le geste.
	\amap\SubscriptionDistributionLib::fillAbsencesLeft(new Collection([$eSubscription['id'] => $eSubscription]));

	$data->absencesAllowed = $eSubscription['absencesAllowed'];
	$data->absencesLeft = $eSubscription['absencesLeft'];

	// Le panneau parle à l'adhérent quand c'est lui qui l'ouvre, et de lui quand c'est le
	// producteur ou son référent.
	$data->forOther = (
		$eSubscription['customer']->canPublic() === FALSE and
		($eSubscription['customerSecond']->empty() or $eSubscription['customerSecond']->canPublic() === FALSE)
	);

};

/**
 * Les permanences que les fiches de la souscription tiennent sur ces dates, que le panneau dit au-dessus
 * de son bouton : l'absence laisse l'inscription en place, et personne n'en est prévenu.
 */
$prepareDuties = function($data, \amap\Subscription $eSubscription, \Collection $cDistribution): \Collection {

	$eConfiguration = $eSubscription['contract']['producer']['amap']->conf(\amap\Configuration::class);

	$data->dutyMode = $eConfiguration['dutyMode'];

	$cCustomer = new Collection([$eSubscription['customer']['id'] => $eSubscription['customer']]);

	if($eSubscription['customerSecond']->notEmpty()) {
		$cCustomer[$eSubscription['customerSecond']['id']] = $eSubscription['customerSecond'];
	}

	return \amap\VolunteerLib::getByCustomersAndDistributions($eConfiguration, $cCustomer, $cDistribution);

};

/**
 * Un panneau de l'absence ouvert par son adresse, dans un nouvel onglet ou rechargé, est la page elle-même : le
 * rechargement qui suit le geste (`ReloadAction`, `document.body.dataset.context` dans `ajax.js`) relit cette adresse,
 * que le geste vient de fermer. Comme la résiliation (`subscription.p.php`, `cancel`), la lecture ne valide donc que
 * le droit, et une date que l'état ferme (`acceptAbsent()`, `acceptKeep()`) mène à la fiche de la souscription plutôt
 * qu'à un refus. La fiche est celle d'où le panneau a été ouvert, que l'adresse porte (`&origin=`, posé par
 * `SubscriptionUi::get()`) : un référent qui est aussi adhérent du contrat ouvre le même panneau depuis l'une ou
 * l'autre. Sans côté, c'est la fiche de l'adhérent. La fiche juge elle-même qui la lit, et montre la date dans son
 * nouvel état, ce qui est tout ce qui reste à lire d'un panneau fermé.
 */
$closedOnSheet = function(\amap\Subscription $eSubscription, bool $accepted): void {

	if($accepted) {
		return;
	}

	$eProducer = $eSubscription['contract']['producer'];

	throw new RedirectAction(match(GET('origin')) {
		\amap\Subscription::PRODUCER => \amap\SubscriptionUi::url($eProducer['producer'], $eSubscription),
		\amap\Subscription::AMAP => \amap\SubscriptionUi::urlCollective($eSubscription),
		default => \amap\SubscriptionUi::urlSubscription($eProducer['amap'], $eSubscription)
	});

};

new \amap\SubscriptionDistributionPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\SubscriptionDistribution', INPUT('id', '?int')))
	->applyElement(fn($data, \amap\SubscriptionDistribution $e) => \amap\SubscriptionDistributionLib::fillPickupDates(new Collection([$e['subscription']['id'] => $e['subscription']])))
	->read('absent', function($data) use ($prepareAbsences, $prepareDuties, $closedOnSheet) {

		$e = $data->e;
		$eSubscription = $e['subscription'];

		$closedOnSheet($eSubscription, $e->acceptAbsent());

		\amap\SubscriptionDistributionLib::prepareHosting($e);
		\amap\SubscriptionDistributionLib::fillWithYear(new Collection([$e, $e['eSubscriptionDistributionHosted']]));
		\amap\SubscriptionDistributionLib::fillFormulaShared($e);

		$e['cDistributionHost'] = ($eSubscription['contract']['absence'] === \amap\Contract::POSTPONE)
			? \amap\SubscriptionDistributionLib::getHosts($e)
			: new \Collection();

		\amap\DistributionLib::fillWithYear($e['cDistributionHost']);

		$prepareAbsences($data, $eSubscription);

		$e['ccVolunteer'] = $prepareDuties($data, $eSubscription, new Collection([$e['distribution']['id'] => $e['distribution']]));

		// Ce que la saison perd, et non le prix de la distribution arrondi, qui peut s'en écarter d'un
		// centime (`getAmountDeducted()`). Un report ne retire rien.
		$data->amountDeducted = match($eSubscription['contract']['absence']) {
			\amap\Contract::DEDUCT => \amap\SubscriptionDistributionLib::getAmountDeducted($eSubscription),
			\amap\Contract::POSTPONE => NULL
		};

		throw new ViewAction($data);

	}, validate: ['canAbsent'])
	->write('doAbsent', function($data) {

		\amap\SubscriptionDistributionLib::absent($data->e, $_POST);

		throw new ReloadAction('amap', 'SubscriptionDistribution::absent');

	}, validate: ['canAbsent'])
	->read('keep', function($data) use ($closedOnSheet) {

		$closedOnSheet($data->e['subscription'], $data->e->acceptKeep());

		\amap\SubscriptionDistributionLib::fillWithYear(new Collection([$data->e]));
		\amap\SubscriptionDistributionLib::fillFormulaShared($data->e);

		$data->e['advanced'] = $data->e->isAdvanced();

		throw new ViewAction($data);

	}, validate: ['canAbsent'])
	->write('doKeep', function($data) {

		\amap\SubscriptionDistributionLib::keep($data->e);

		throw new ReloadAction('amap', 'SubscriptionDistribution::kept');

	}, validate: ['canAbsent']);

// Le bouton « Poser une absence » de la fiche, au-dessus de la grille : le panneau part de la
// souscription et demande d'abord la date manquée. `canAbsent()` y pèse l'acteur sans le délai, que
// chaque date pèse ensuite pour son compte, et le panneau dit pourquoi aucune ne passe.
new \amap\SubscriptionPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\Subscription', INPUT('id', '?int')))
	->applyElement(fn($data, \amap\Subscription $e) => \amap\SubscriptionDistributionLib::fillPickupDates(new Collection([$e['id'] => $e])))
	->read('absentNew', function($data) use ($prepareAbsences, $prepareDuties, $closedOnSheet) {

		$closedOnSheet($data->e, $data->e->acceptAbsent());

		$prepareAbsences($data, $data->e);

		$data->eSubscriptionDistribution = \amap\SubscriptionDistributionLib::getNewAbsent($data->e);

		\amap\DistributionLib::fillWithYear($data->eSubscriptionDistribution['cSubscriptionDistributionAbsentable']->getColumnCollection('distribution'));
		\amap\DistributionLib::fillWithYear($data->eSubscriptionDistribution['cDistributionHost']);

		$data->refusal = \amap\SubscriptionDistributionLib::getNewAbsentRefusal($data->eSubscriptionDistribution, $data->absencesLeft);

		$data->eSubscriptionDistribution['ccVolunteer'] = $prepareDuties($data, $data->e, $data->eSubscriptionDistribution['cSubscriptionDistributionAbsentable']->getColumnCollection('distribution'));

		throw new ViewAction($data);

	}, validate: ['canAbsent'])
	->write('doAbsentNew', function($data) {

		\amap\SubscriptionDistributionLib::fillAbsencesLeft(new Collection([$data->e['id'] => $data->e]));
		\amap\SubscriptionDistributionLib::absentNew(\amap\SubscriptionDistributionLib::getNewAbsent($data->e), $_POST);

		throw new ReloadAction('amap', 'SubscriptionDistribution::absent');

	}, validate: ['canAbsent']);
?>
