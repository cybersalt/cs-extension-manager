<?php

/**
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csextensionmanager\Administrator\Controller;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csextensionmanager\Administrator\Helper\CatalogHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\PermissionHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\StateHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\SupportHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

/**
 * Support screen (Joomla Brain: Support screen with a message form): sends
 * the message form to the support email in Options > Support, through the
 * site's own mailer, with the site details listed on the screen. If the site
 * can't send mail, the message is shown again so it can be copied.
 *
 * @since  0.2.0
 */
final class SupportController extends BaseController
{
    /**
     * Message types; each has a COM_CSEXTENSIONMANAGER_SUPPORT_TYPE_<X> string.
     *
     * @var    string[]
     * @since  0.2.0
     */
    public const TYPES = ['bug', 'feature', 'question', 'idea', 'other'];

    /**
     * User state key for the form values (kept when something has to be
     * fixed) and for the text of a message the site couldn't send.
     *
     * @var    string
     * @since  0.2.0
     */
    public const STATE = 'com_csextensionmanager.support';

    /**
     * Seconds between two messages from the same session.
     *
     * @var    integer
     * @since  0.2.0
     */
    private const WAIT = 60;

    /**
     * @return  void
     *
     * @since   0.2.0
     */
    public function submit(): void
    {
        $this->checkToken();
        PermissionHelper::requireView();

        $user  = $this->app->getIdentity();
        $input = $this->app->getInput()->post;
        $data  = [
            'type'    => strtolower(trim($input->getString('support_type', ''))),
            'subject' => trim($input->getString('support_subject', '')),
            'message' => trim((string) $input->getRaw('support_message', '')),
            'email'   => trim($input->getString('support_email', (string) $user->email)),
            'attach'  => $input->getInt('support_attach', 0) === 1 ? '1' : '0',
        ];

        $this->setRedirect(Route::_('index.php?option=com_csextensionmanager&view=support', false));
        $this->app->setUserState(self::STATE . '.data', $data);
        $this->app->setUserState(self::STATE . '.unsent', null);

        $error = match (true) {
            !\in_array($data['type'], self::TYPES, true)                           => Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_ERROR_TYPE'),
            mb_strlen($data['subject']) < 3 || mb_strlen($data['subject']) > 200   => Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_ERROR_SUBJECT'),
            mb_strlen($data['message']) < 10 || mb_strlen($data['message']) > 5000 => Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_ERROR_MESSAGE'),
            !filter_var($data['email'], FILTER_VALIDATE_EMAIL)                     => Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_ERROR_EMAIL'),
            default                                                                => '',
        };

        if ($error !== '') {
            $this->setMessage($error, 'error');

            return;
        }

        // One message a minute per session, so the site's mailer can't be used to flood.
        $last = (int) $this->app->getUserState(self::STATE . '.sent_at', 0);

        if (time() - $last < self::WAIT) {
            $this->setMessage(Text::sprintf('COM_CSEXTENSIONMANAGER_SUPPORT_ERROR_WAIT', self::WAIT - (time() - $last)), 'error');

            return;
        }

        $this->app->setUserState(self::STATE . '.sent_at', time());

        $to = SupportHelper::getEmail();
        $to = filter_var($to, FILTER_VALIDATE_EMAIL) ? $to : SupportHelper::DEFAULT_EMAIL;

        // Mail headers are one line: no CR/LF from the subject.
        $subjectLine = trim(preg_replace('/[\r\n\t]+/', ' ', $data['subject']) ?? '');

        // Language strings may hold entities; mail subjects are plain text.
        $typeLabel = html_entity_decode(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_TYPE_' . strtoupper($data['type'])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $subject   = '[Extensions Manager Support] ' . $typeLabel . ': ' . $subjectLine;

        try {
            $details = SupportHelper::getSiteDetails(StateHelper::enrich(CatalogHelper::get()['items']));
        } catch (\Throwable $e) {
            $details = [];
        }

        $body = $data['message'] . "\n\n" . str_repeat('-', 60) . "\n\n"
            . SupportHelper::detailsText($details + [
                'sender'   => $user->name . ' <' . $user->email . '>',
                'reply_to' => $data['email'],
            ]);

        if ($data['attach'] === '1') {
            $problems = SupportHelper::recentProblems(10);
            $body    .= "\nNewest warnings and errors from the History\n-------------------------------------------\n"
                . ($problems !== '' ? $problems : "(none)\n");
        }

        try {
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $mailer->addRecipient($to);
            $mailer->addReplyTo($data['email'], (string) $user->name);
            $mailer->setSubject($subject);
            $mailer->setBody($body);
            $mailer->isHtml(false);

            if ($mailer->Send() !== true) {
                throw new \RuntimeException('The mailer returned false.');
            }
        } catch (\Throwable $e) {
            Log::add('cs-extension-manager support message not sent: ' . $e->getMessage(), Log::ERROR, 'com_csextensionmanager');
            $this->app->setUserState(self::STATE . '.unsent', 'To: ' . $to . "\nSubject: " . $subject . "\n\n" . $body);
            $this->setMessage(Text::sprintf('COM_CSEXTENSIONMANAGER_SUPPORT_ERROR_MAIL', $to), 'error');

            return;
        }

        $this->app->setUserState(self::STATE . '.data', null);
        $this->setMessage(Text::sprintf('COM_CSEXTENSIONMANAGER_SUPPORT_SENT', $to));
    }
}
