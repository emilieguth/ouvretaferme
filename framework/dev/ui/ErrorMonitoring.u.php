<?php
namespace dev;

/**
 * Monitor errors
 */
class ErrorMonitoringUi {

	public function __construct() {

		\Asset::css('dev', 'dev.css');
		\Asset::js('dev', 'dev.js');

		\Asset::css('dev', 'monitoring.css');
		\Asset::js('dev', 'monitoring.js');

	}

	/**
	 * Get form to search errors by message
	 *
	 * @return string
	 */
	public function getSearchForm(int $nError, \Search $search): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/dev/admin/', ['method' => 'get', 'class' => 'util-search']);
			$h .= $form->searchField($form->text('message', $search->get('message'), ['placeholder' => s("Message")]));
			$h .= $form->searchField($form->text('user', $search->get('user'), ['placeholder' => s("Utilisateur"), 'prepend' => '#']));
			$h .= $form->searchField($form->select('unexpected', [
				0 => s("Sans Unexpected"),
				1 => s("Avec Unexpected")
			], (int)$search->get('unexpected'), ['required' => TRUE]));
			$h .= $form->searchSubmit('/dev/admin/', $search->notEmpty(), $nError);
		$h .= $form->close();

		return $h;

	}

	/**
	 * Get form to close errors by message
	 *
	 * @return string
	 */
	public function getCloseForm(): string {

		\Asset::css('dev', 'admin.css');

		$form = new \util\FormUi();

		$h = '<div class="admin-dev-close">';

			$h .= $form->openAjax('/dev/admin/:doStatusByMessage');
				$h .= $form->inputGroup(
					$form->text('message', '', ['style' => 'width: 300px', 'placeholder' => s("Valider les erreurs contenant...")]).
					$form->submit(\Asset::icon('check'), ['class' => 'btn btn-only-icon btn-primary', 'data-confirm' => s("Valider ces erreurs ?")])
				);
			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Display errors from a collection
	 */
	public function getErrors(\Collection $cError): string {

		$h = '<div class="util-overflow-xs stick-sm">';
			$h .= '<table id="errors-monitoring" class="tr-even">';

			$selectedDate = NULL;

			foreach($cError as $eError) {

				$date = \util\DateUi::textual($eError['createdAt'], \util\DateUi::DATE);

				if($selectedDate !== $date) {
					$h .= '<tr class="new-day">
						<td colspan="4">'.$date.'</td>
					</tr>';
					$selectedDate = $date;
				}

				if(mb_strlen($eError['message']) > 15000) {
					$message = mb_substr($eError['message'], 0, 12000).'...';
				} else {
					$message = $eError['message'];
				}

				$h .= '<tr class="status-'.$eError['status'].'">';


				switch($eError['type']) {

					case Error::EXCEPTION :
						$type = '<span class="color-danger">Exception</span>';
						break;

					case Error::UNEXPECTED :
						$type = 'Unexpected';
						break;

					case Error::INTEGRITY :
						$type = '<span class="color-danger">Integrity</span>';
						break;

					default :

						switch($eError['code']) {

							case 'Fatal' :
								$type = '<span class="color-danger">'.$eError['code'].'</span>';
								break;

							case 'Warning' :
								$type = '<span class="color-warning">'.$eError['code'].'</span>';
								break;

							case 'Notice' :
								$type = '<span>'.$eError['code'].'</span>';
								break;

							default :
								$type = $eError['code'];
								break;

						}

				}

				$h .= '<td class="td-min-content">'.$type.'</td>';

				$h .= '<td class="td-vertical-align-top">';
					$h .= '<div class="dev-error-main">';
						$h .= '<div>';
							if($eError['type'] !== Error::ANDROID and $eError['type'] !== Error::IOS) {
								$h .= encode(substr($eError['request'], 0, 100)).(strlen($eError['request']) > 100 ? '...' : '');
							} else {
								if($this->isAndroidRobot($eError['cParameter'])) {
									$h .= s("[Robot Google]").' ';
								}
								$h .= ucfirst($eError['type']);
							}
						$h .= '</div>';
						$h .= '<div>';
							$h .= strtoupper($eError['mode']);
							if($eError['modeVersion'] !== NULL) {
								$h .= ' '.encode($eError['modeVersion']);
							}
							if($eError['method'] !== NULL) {
								$h .= ' | '.encode($eError['method']);
							}
							if($eError['tag'] !== NULL) {
								$h .= ' | TAG '.encode($eError['tag']);
							}
						$h .= '</div>';
					$h .= '</div>';
				$h .= '<a data-action="admin-error-expand" class="dev-error-message"';
				if($eError['deprecated']) {
					$h .= ' style="text-decoration: line-through"';
				}
				$h .= '>'.encode($message).'</a>';

				$other = [];

				if($eError['file'] or $eError['line']) {
					$other[] = LIME_DIRECTORY.'/'.$eError['file'].' +'.$eError['line'];
				}

				if($eError['user']->notEmpty()) {
					$other[] = s("Utilisateur {user}", ['user' => '<a href="/user/admin/?id='.$eError['user']['id'].'">#'.$eError['user']['id'].'</a>']);
				} else {
					$other[] = '<i>'.s("Utilisateur anonyme").'</i>';
				}

				if($eError['browser']) {
					$other[] = $eError['browser'];
				}

				if($eError['server']) {
					$other[] = $eError['server'];
				}

				if($eError['device']) {
					$other[] = $eError['device'];
				}

				$h .= '<div class="dev-error-other">'.implode(' | ', $other).'</div>';

				$h .= '<div class="dev-error-trace"';
				if($cError->count() === 1) {
					$h .= ' style="display: inline"';
				}
				$h .= '>';

				if($eError['cTrace']->count() > 0) {
					$h .= '<h5>Stack trace:</h5>';
					$h .= TraceLib::getHttp($eError['cTrace']);
				}

				if($eError['data']) {
					$h .= '<h5>Data:</h5>'."\n";
					$h .= ErrorPhpLib::getData($eError['data']);
				}

				if($eError['cParameter']->count() > 0) {

					$h .= '<h5>Parameters:</h5>';
					$h .= '<table>';

					foreach($eError['cParameter'] as $eParameter) {

						$data = unserialize($eParameter['value']);

						$h .= '<tr>
							<td>'.$eParameter['type'].'</td>
							<td>'.encode($eParameter['name']).'</td>
							<td>'.\util\TextUi::multiline(is_array($data) ? var_export($data, TRUE) : $data).'</td>
						</tr>';
					}

					$h .= '</table>';

				}

				$h .= '<h5>Link:</h5>';
				$h .= new \util\FormUi()->text('', \Lime::getUrl().'/dev/admin/?id='.$eError['id']);

				if($eError['referer']) {
					$h .= '<br />Referer: '.encode($eError['referer']);
				}

				$h .= '</div>';
				$h .= '</td>';
				$h .= '<td class="text-center">'.\util\DateUi::getTime($eError['createdAt']).'</td>';
				$h .= '<td id="error-status-'.$eError['id'].'" class="dev-error-checked">';
					$h .= $this->getErrorStatus($eError);
				$h .= '</td>';

				$h .= '</tr>';

			}

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public function getErrorStatus(Error $eError): string {

		if($eError['status'] === Error::OPEN) {
			return '<a data-ajax="/dev/admin/:doStatus" post-id="'.$eError['id'].'">'.\Asset::icon('check').'</a>';
		} else {
			return \Asset::icon('check');
		}

	}

	private function isAndroidRobot(\Collection $cParameter): bool {

		if($cParameter->count() === 0) {
			return FALSE;
		}

		foreach($cParameter as $eParameter) {

			$data = unserialize($eParameter['value']);

			if($eParameter['name'] === 'PHONE_MODEL' and strtolower($data) === 'full android on emulator') {
				return TRUE;
			}

		}

		return FALSE;

	}

}
?>
