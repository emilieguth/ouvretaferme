<?php
namespace learning;

/**
 * La réunion Zoom d'une date en visio, créée depuis l'écran pour le réseau de
 * `LearningSetting::$structureZoom`. Le connecteur Zoom est fermé à la publication : il répond aux
 * événements de cette classe par son observateur, et la copie publique, où le réseau vaut NULL, ne
 * les émet jamais.
 */
class VisioLib {

	use \Notifiable;

	/**
	 * Pose `zoomJoinUrl` sur chaque date : l'adresse commune de sa réunion Zoom, NULL sans réunion.
	 * Seules les dates du réseau sont lues, les autres restent à NULL sans requête.
	 */
	public static function fillZoomMeeting(\Collection $cDate): void {

		$cDate->setColumn('zoomJoinUrl', NULL);

		// Les dates mêmes, que l'observateur complète : `find()` en rendrait des copies
		$cDateZoom = $cDate->find(fn(Date $eDate) => $eDate['course']->isZoomNetwork(), clone: FALSE);

		if($cDateZoom->notEmpty()) {
			self::notify('fillZoomMeeting', $cDateZoom);
		}

	}

	/**
	 * `fillZoomMeeting()` sur la date de chaque inscription, pour les écrans où la personne lit sa
	 * ligne (`Date::getTraineeLink()`).
	 */
	public static function fillZoomMeetingByEnrollments(\Collection $cDateEnrollment): void {
		self::fillZoomMeeting($cDateEnrollment->makeCollection(fn(DateEnrollment $eDateEnrollment) => $eDateEnrollment['date']));
	}

	/**
	 * Pose `visioLink` sur chaque inscription : le lien de la visio que ses e-mails lui donnent. Sur une
	 * date qui a une réunion Zoom, c'est le lien personnel de l'inscription, que l'observateur relit en
	 * base, NULL tant que `createZoomRegistrants()` ne l'a pas créé : jamais l'adresse commune, qui
	 * ferait entrer avec le lien d'une autre personne. Ailleurs, le lien de la date. Rien ne part
	 * chez Zoom : la lecture se fait aussi dans une transaction.
	 */
	public static function fillVisioLink(\Collection $cDateEnrollment): void {

		foreach($cDateEnrollment as $eDateEnrollment) {
			$eDateEnrollment['visioLink'] = $eDateEnrollment['date']['link'];
		}

		// Les inscriptions mêmes, que l'observateur complète : `find()` en rendrait des copies
		$cDateEnrollmentZoom = $cDateEnrollment->find(fn(DateEnrollment $eDateEnrollment) => $eDateEnrollment['date']['course']->isZoomNetwork(), clone: FALSE);

		if($cDateEnrollmentZoom->notEmpty()) {
			self::notify('fillZoomRegistrant', $cDateEnrollmentZoom);
		}

	}

	/**
	 * Crée chez Zoom le lien personnel de chaque inscription de la date qui va le recevoir, sous
	 * l'adresse, le prénom et le nom auxquels son e-mail part. Une date sans réunion Zoom, ou dont le
	 * lien posé à la main a pris la place de l'adresse de sa réunion (`fillZoomMeeting()`), ne crée
	 * rien. Rend les inscriptions qui n'ont pas de lien, par nom d'échec, que `DateLib::sendLink()`
	 * lève après l'envoi des autres : leur e-mail ne part pas, et leur trace reste vide.
	 *
	 * Chaque personne coûte jusqu'à quatre appels réseau (`ZoomLib::addRegistrant()`) : la méthode
	 * s'appelle hors de toute transaction.
	 *
	 * @return array<string, \Collection>
	 */
	public static function createZoomRegistrants(Date $eDate, \Collection $cDateEnrollment): array {

		$eDate->expects(['course', 'link']);

		if($cDateEnrollment->empty()) {
			return [];
		}

		self::fillZoomMeeting(new \Collection([$eDate]));

		if($eDate['zoomJoinUrl'] === NULL) {
			return [];
		}

		$sameEmailIds = self::getSameEmailIds(new \Collection([$eDate]));

		$failures = [];
		$people = [];

		foreach($cDateEnrollment as $eDateEnrollment) {

			$firstName = $eDateEnrollment->getFirstName();

			if(in_array($eDateEnrollment['id'], $sameEmailIds, TRUE)) {
				$failures[$eDateEnrollment['id']] = 'linkSameEmail';
			} else if($firstName === NULL) {
				$failures[$eDateEnrollment['id']] = 'linkNoFirstName';
			} else {
				$people[] = [
					'eDateEnrollment' => $eDateEnrollment,
					'email' => $eDateEnrollment->getEmail(),
					'firstName' => $firstName,
					'lastName' => $eDateEnrollment->getLastName(),
				];
			}

		}

		if($people !== []) {

			$outputs = self::notify('createZoomRegistrants', $eDate, $people);

			// Sans connecteur, aucun lien personnel ne peut exister : `fillVisioLink()` rend alors le lien de la date.
			if($outputs !== []) {
				$failures += $outputs[0];
			}

		}

		$cDateEnrollmentByFailure = [];

		foreach($cDateEnrollment as $eDateEnrollment) {

			if(array_key_exists($eDateEnrollment['id'], $failures)) {
				$cDateEnrollmentByFailure[$failures[$eDateEnrollment['id']]] ??= new \Collection();
				$cDateEnrollmentByFailure[$failures[$eDateEnrollment['id']]][$eDateEnrollment['id']] = $eDateEnrollment;
			}

		}

		return $cDateEnrollmentByFailure;

	}

	/**
	 * Les inscriptions confirmées qui n'auront pas de lien personnel, sur les dates dont la réunion
	 * Zoom est celle de leur lien : Zoom peut rendre le même lien à une même adresse (la référence
	 * de Zoom ne décrit pas ce cas), et deux inscriptions
	 * confirmées de la date sous la même adresse, comparée sans casse, se partageraient l'appareil
	 * autorisé. Le lien revient à la première inscrite, et les suivantes attendent une autre adresse
	 * (décidé le 2026-11-30). `createZoomRegistrants()` les signale à chaque envoi, et le nombre des
	 * personnes qui attendent le lien (`DateEnrollmentLib::fillLinkRecipients()`) ne les compte pas,
	 * pour que l'envoi ne se redemande pas sans fin. Rend leurs identifiants.
	 *
	 * @return list<int>
	 */
	public static function getSameEmailIds(\Collection $cDate): array {

		// Les dates mêmes, que `fillZoomMeeting()` complète : `find()` en rendrait des copies
		$cDateZoom = $cDate->find(fn(Date $eDate) => $eDate['course']->isZoomNetwork(), clone: FALSE);

		if($cDateZoom->empty()) {
			return [];
		}

		self::fillZoomMeeting($cDateZoom);

		$cDateMeeting = $cDateZoom->find(fn(Date $eDate) => $eDate['zoomJoinUrl'] !== NULL);

		if($cDateMeeting->empty()) {
			return [];
		}

		$ids = [];
		$firsts = [];

		// La première inscrite est la plus ancienne ligne : `requestedAt` est reposé à la réouverture.
		foreach(DateEnrollmentLib::getConfirmedByDates($cDateMeeting) as $eDateEnrollment) {

			$email = $eDateEnrollment->getEmail();

			if($email === NULL) {
				continue;
			}

			$key = $eDateEnrollment['date']['id'].'-'.mb_strtolower($email);

			if(array_key_exists($key, $firsts)) {
				$ids[] = $eDateEnrollment['id'];
			} else {
				$firsts[$key] = $eDateEnrollment['id'];
			}

		}

		return $ids;

	}

	/**
	 * Les inscriptions quittent la réunion Zoom de leur date, annulées ou parties sur une autre date :
	 * l'observateur retire leur lien personnel dans la transaction de l'appelant, et le refuse chez
	 * Zoom une fois celle-ci validée. Rien ne part sans connecteur.
	 */
	public static function deleteZoomRegistrants(\Collection $cDateEnrollment): void {

		if($cDateEnrollment->notEmpty()) {
			self::notify('deleteZoomRegistrants', $cDateEnrollment);
		}

	}

	/**
	 * Deux inscriptions de la même personne sur la date se fondent en une au rattachement à son
	 * compte : l'observateur passe le lien personnel de la ligne écartée à la ligne gardée qui n'en a
	 * pas, dans la transaction de l'appelant, et le retire sinon. Rend vrai quand le lien a changé de
	 * ligne, faux sans connecteur, où aucun lien personnel n'existe.
	 */
	public static function moveZoomRegistrant(DateEnrollment $eDateEnrollmentFrom, DateEnrollment $eDateEnrollmentTo): bool {

		$outputs = self::notify('moveZoomRegistrant', $eDateEnrollmentFrom, $eDateEnrollmentTo);

		return ($outputs !== [] and $outputs[0]);

	}

	/**
	 * Pose `linkGuests` sur chaque date : le nombre d'invités de sa formation qui attendent leur lien
	 * personnel sur sa réunion Zoom, que `Date::acceptSendLink()` compte avec les inscrits. Les
	 * invités ne sont pas inscrits : ils reçoivent leur lien à l'envoi de celui de la date, et ne
	 * comptent dans aucune place. 0 hors du réseau, sans réunion, et sans connecteur.
	 */
	public static function fillZoomGuests(\Collection $cDate): void {

		$cDate->setColumn('linkGuests', 0);

		// Les dates mêmes, que l'observateur complète : `find()` en rendrait des copies
		$cDateZoom = $cDate->find(fn(Date $eDate) => $eDate['course']->isZoomNetwork(), clone: FALSE);

		if($cDateZoom->notEmpty()) {
			self::notify('fillZoomGuests', $cDateZoom);
		}

	}

	/**
	 * Pose `zoomGuests` sur la formation : le nombre de ses invités, que l'onglet Dates de l'éditeur
	 * montre sur le bouton qui mène à leur liste, NULL hors du réseau, sans connecteur, et pour qui
	 * n'écrit pas la formation, qui n'a pas ce bouton.
	 */
	public static function fillZoomGuestCount(Course $eCourse): void {

		$eCourse['zoomGuests'] = NULL;

		if(
			$eCourse->isZoomNetwork() === FALSE or
			$eCourse->canWrite() === FALSE
		) {
			return;
		}

		$outputs = self::notify('countZoomGuests', $eCourse);

		if($outputs !== []) {
			$eCourse['zoomGuests'] = $outputs[0];
		}

	}

	/**
	 * Crée chez Zoom le lien personnel des invités de la formation qui n'en ont pas sur la réunion de
	 * la date. Rend les invités sans lien, que `failZoomGuests()` lève après l'envoi, dans une forme
	 * que seul l'observateur lit. Chaque invité coûte jusqu'à quatre appels réseau : la méthode s'appelle hors
	 * de toute transaction, comme `createZoomRegistrants()`. Une date dont le lien ne part plus
	 * (`Date::isLinkOpen()`) ne crée rien : l'envoi qui suit la refuse.
	 */
	public static function createZoomGuestRegistrants(Date $eDate): array {

		$eDate->expects(['course', 'link']);

		if(
			$eDate['course']->isZoomNetwork() === FALSE or
			$eDate->isLinkOpen() === FALSE
		) {
			return [];
		}

		$outputs = self::notify('createZoomGuestRegistrants', $eDate);

		return ($outputs === []) ? [] : $outputs[0];

	}

	/**
	 * Envoie leur lien personnel aux invités qui l'ont sur la réunion de la date et ne l'ont pas reçu,
	 * dans la transaction de l'appelant. Rend le nombre d'e-mails partis.
	 */
	public static function sendZoomGuestLinks(Date $eDate): int {

		$eDate->expects(['course', 'link']);

		if($eDate['course']->isZoomNetwork() === FALSE) {
			return 0;
		}

		$outputs = self::notify('sendZoomGuestLinks', $eDate);

		return ($outputs === []) ? 0 : $outputs[0];

	}

	/**
	 * Lève les échecs que `createZoomGuestRegistrants()` a rendus, un par cause.
	 */
	public static function failZoomGuests(array $failures): void {

		if($failures !== []) {
			self::notify('failZoomGuests', $failures);
		}

	}

	/**
	 * La formation est supprimée : ses invités partent avec elle. Les réunions de ses dates, et les
	 * liens personnels qu'elles portent, sont déjà partis avec chaque date (`deleteZoomMeeting()`).
	 */
	public static function deleteZoomGuests(Course $e): void {
		self::notify('deleteZoomGuests', $e);
	}

	/**
	 * L'horaire de la date a changé : l'observateur le reporte sur sa réunion Zoom une fois la
	 * transaction de l'appelant validée.
	 */
	public static function updateZoomMeeting(Date $e): void {
		self::notify('updateZoomMeeting', $e);
	}

	/**
	 * La date est annulée ou supprimée : l'observateur retire sa réunion Zoom et les liens personnels
	 * de ses inscriptions dans la transaction de l'appelant, et supprime la réunion chez Zoom une fois
	 * celle-ci validée.
	 */
	public static function deleteZoomMeeting(Date $e): void {
		self::notify('deleteZoomMeeting', $e);
	}

	/**
	 * Crée la réunion Zoom de la date, ou relit celle qui existe, puis écrit son adresse commune dans
	 * le lien de la visio par le chemin du panneau (`DateLib::update()`), qui remet l'envoi du lien à
	 * vide quand il change. Rend `allowMultipleDevices` de la réunion créée, vrai quand Zoom n'a pas
	 * retenu le réglage d'un seul appareil par lien, et NULL quand la réunion existait déjà : son
	 * adresse gardée est seulement reposée. Un échec de Zoom est levé sur `Date` par l'observateur,
	 * une adresse refusée par `Date::link.check`, et rien n'est écrit sur la date. Après un échec, la
	 * méthode rend FALSE, qui ne dit alors rien de la réunion : l'appelant lit l'échec levé par son
	 * `FailWatch` avant la valeur rendue.
	 *
	 * La réunion se crée sous un verrou que seul ce qui est validé en base protège : l'appel part hors
	 * de toute transaction, et l'écriture du lien ouvre la sienne ensuite. Quand celle-ci n'aboutit
	 * pas, la réunion reste gardée avec son adresse, que le même geste repose ensuite.
	 */
	public static function createZoomMeeting(Date $e): ?bool {

		$e->expects(['course' => ['name']]);

		$outputs = self::notify('createZoomMeeting', $e, $e['course']['name']);

		if($outputs === []) {
			Date::fail('zoomNotConfigured');
			return FALSE;
		}

		[$meeting] = $outputs;

		if($meeting === NULL) {
			return FALSE;
		}

		$fw = new \FailWatch();

		$e->build(['link'], ['link' => $meeting['joinUrl']]);

		$fw->validate();

		DateLib::update($e, ['link']);

		return $meeting['allowMultipleDevices'];

	}

}
?>
