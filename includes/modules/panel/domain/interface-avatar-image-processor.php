<?php
/**
 * Avatar image processor contract.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Domain
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Domain;

use Hubu\Panel\Domain\Dto\Avatar_Data;
use Hubu\Panel\Domain\Value_Objects\Avatar_Candidate;
use Hubu\Panel\Domain\Value_Objects\Avatar_Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar_Image_Processor_Interface.
 *
 * Inspection and re-encoding are deliberately separate calls: inspection
 * produces pure data the Application layer judges against the policy, and only
 * an upload that passed every gate is ever handed to the (expensive) encoder.
 */
interface Avatar_Image_Processor_Interface {

	/**
	 * Determine what an uploaded file actually is, by reading its content.
	 *
	 * @param string $path Absolute path to the uploaded temp file.
	 * @return Avatar_Candidate|null Null when the file is not a decodable image.
	 */
	public function inspect( string $path ): ?Avatar_Candidate;

	/**
	 * Whether the runtime image editor can write the policy's output format.
	 *
	 * @param string $mime Target output MIME type.
	 * @return bool
	 */
	public function supports_output( string $mime ): bool;

	/**
	 * Re-encode an accepted upload into the full set of square sizes.
	 *
	 * Every byte written is produced by the image editor, which is what makes
	 * EXIF payloads, appended data and polyglot structures inert.
	 *
	 * @param string        $source    Absolute path to the accepted source file.
	 * @param string        $directory Absolute target directory.
	 * @param Avatar_Policy $policy    Active policy.
	 * @return Avatar_Data Record describing what was written.
	 * @throws \Hubu\Core\Exceptions\Hubu_Exception When encoding or writing fails.
	 */
	public function process( string $source, string $directory, Avatar_Policy $policy ): Avatar_Data;
}
