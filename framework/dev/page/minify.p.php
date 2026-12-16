<?php

/**
 * Gets minified files
 */
new Page()
	->get('/minify/{version}/{filename}', function($data) {

		$isCrawler = (\util\DeviceLib::get() === 'crawler');

		$version = GET('version');
		$filename = GET('filename');

		if(str_contains($filename, '.') === FALSE) {

			if($isCrawler === FALSE) { // Crawlers may have a weird behavior
				throw new NotExpectedAction('Invalid filename');
			} else {
				throw new StatusAction(410);
			}


		}

		[, $type] = explode('.', $filename, 2);

		$contentType = match($type) {
			'css' => 'text/css',
			'js' => 'application/javascript',
			default => throw new NotExpectedAction('Wrong type asked')
		};

		$files = explode(',', GET('m'));

		// Le site n'émet jamais deux fois le même fichier (MinifyLib::extractFiles()), et une liste qui le
		// répète ferait écrire autant de copies sur le disque
		if(count(array_unique($files)) !== count($files)) {
			throw new StatusAction(410);
		}

		// Check filename consistency
		$filenameCheck = \dev\MinifyLib::buildFilename($files, $type);

		if($filenameCheck !== $filename) {
			throw new StatusAction(410);
		}

		// Check version consistency
		$versionCheck = \Asset::getVersion();

		if($versionCheck !== $version) {

			if(LIME_ENV !== ENV_DEV) {
				throw new RedirectAction('/minify/'.$versionCheck.'/'.$filename.'?m='.urlencode(GET('m')));
			} else {
				throw new Exception('Version mismatch ('.$versionCheck.' expected, '.$version.' got)');
			}

		}

		$realDirectory = \dev\DevSetting::MINIFY_DIRECTORY.'/main/'.$version;
		$realFilename = $realDirectory.'/'.$filename;

		if(file_exists($realFilename) === FALSE) {

			$content = '';
			$complete = TRUE;

			foreach($files as $file) {

				$filepath = \dev\MinifyLib::getFilePath($file, $type);

				if($filepath === NULL) {
					throw new StatusAction(410);
				}

				if(is_file($filepath)) {
					$content .= file_get_contents($filepath)."\n";
				} else {

					if($isCrawler === FALSE) {
						if(\user\ConnectionLib::isSuper()) {
							throw new Exception('File \''.$file.'\' does not exist');
						} else {
							throw new NotExpectedAction('File \''.$file.'\' does not exist');
						}
					} else {
						// Just ignore the file for crawlers
						$complete = FALSE;
					}

				}
			}

			// Some replacements
			$content = str_replace('"use strict";', '', $content); // Not compatible with ES6

			// Une liste se compose librement dans l'adresse, et chacune écrirait son fichier : seule une liste
			// dont tous les fichiers existent s'écrit, et dans la limite de MinifyLib::MAX_FILES et de
			// MinifyLib::MAX_BYTES par version. Au-delà, le contenu est servi sans être gardé.
			if(
				$complete === FALSE or
				\dev\MinifyLib::isFull($realDirectory)
			) {
				throw new DataAction($content, $contentType);
			}

			// we do not generate the file if it is being generated already by another user
			if(Cache::redis()->add('minify-'.$realFilename, 'lock', 60) !== FALSE) {

				// Le verrou ne vaut que pour ce fichier, et le répertoire pour toute la version : au premier
				// affichage après une mise en production, deux feuilles d'une même page se génèrent en même
				// temps et l'autre peut créer le répertoire entre le test et le mkdir(). Le gestionnaire
				// d'erreurs ignorant @, il est coupé le temps de l'appel ; un vrai échec lèvera de toute
				// façon au file_put_contents() qui suit.
				if(is_dir($realDirectory) === FALSE) {
					\dev\ErrorPhpLib::doNothingFromError(TRUE);
					mkdir($realDirectory, 0777, TRUE);
					\dev\ErrorPhpLib::doNothingFromError(FALSE);
				}

				file_put_contents($realFilename, $content);

				Cache::redis()->delete('minify-'.$realFilename);

			}

		} else {

			$content = file_get_contents($realFilename);

		}

		throw new DataAction($content, $contentType);

	});
?>
