<?php

namespace Modules\PmproFreescout\Http\Controllers;

use App\Mailbox;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

class PmproFreescoutController extends Controller
{

    /**
     * Every action in this controller needs a logged-in helpdesk user,
     * the same way FreeScout's core controllers do it.
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Function to show the settings page for Paid Memberships Pro authentication.
     */
    public function mailboxSettings($id) {
        // Find the mailbox ID.
        $mailbox = Mailbox::findOrFail($id);

       $settings = \PmproFreescout::getMailboxSettings($mailbox);

        return view('pmprofreescout::mailbox_settings', [
            'settings' => [
                'pmpro.url' => $settings['url'] ?? '',
                'pmpro.username' => $settings['username'] ?? '',
                'pmpro.password' => $settings['password'] ?? '',
            ],
            'mailbox' => $mailbox
        ]);
    }

    /**
     * Save the settings and reload the page.
     */
    public function mailboxSettingsSave($id, Request $request) {
        // Find the mailbox ID.
        $mailbox = Mailbox::findOrFail($id);

        $settings = $request->settings ?: [];

        if (!empty($settings)) {
            foreach ($settings as $key => $value) {
                $settings[str_replace('pmpro.', '', $key)] = $value;
                unset($settings[$key]);
            }
        }

        $mailbox->setMetaParam('pmpro', $settings);
        $mailbox->save();

        return redirect()->route('mailboxes.pmprofreescout', ['id' => $id]);
    }

    /**
     * Ajax function to get updated orders from API.
     */
    public function ajax(Request $request) {

        $response = [
            'status' => 'error',
            'msg'    => '', // this is error message
        ];

        switch( $request->action ) {
            case 'orders':
                // Get orders and stuff.
                // Get the Mailbox. The user must be allowed to view it.
                $mailbox = Mailbox::findOrFail( $request->mailbox_id );
                if ( ! $request->user()->can( 'view', $mailbox ) ) {
                    abort( 403 );
                }

                // Only use this mailbox's own PMPro credentials. Never fall back to the global config here.
                if ( ! \PmproFreescout::isMailboxApiEnabled( $mailbox ) ) {
                    $response['msg'] = __( 'Paid Memberships Pro is not set up for this mailbox.' );
                    break;
                }

                if ( ! filter_var( $request->customer_email, FILTER_VALIDATE_EMAIL ) ) {
                    $response['msg'] = __( 'Invalid email address.' );
                    break;
                }

                $settings = \PmproFreescout::getMailboxSettings( $mailbox );
                $results = \PmproFreescout::apiGetMemberInfo( $request->customer_email, $mailbox, true ); //Force to get uncached data!

                $response['html'] = \View::make('pmprofreescout::partials/orders', [
                    'results'        => $results['data'],
                    'error'          => $results['error'],
                    'customer_email' => $request->customer_email,
                    'load'           => false,
                    'url'            => \PmproFreescout::getSanitizedUrl( $settings['url'] ),
                ])->render();

                $response['status'] = 'success';
                break;
        }
        return \Response::json($response);
    }

} //End of Class
