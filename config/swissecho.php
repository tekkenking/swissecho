<?php

use Tekkenking\Swissecho\Routes\Sms\Gateways\Montnets\Montnets;
use Tekkenking\Swissecho\Routes\Sms\Gateways\Nigerianbulksms\Nigerianbulksms;
use Tekkenking\Swissecho\Routes\Sms\Gateways\Routemobile\RouteMobile;
use Tekkenking\Swissecho\Routes\Sms\Gateways\Smsbroadcast\SmsBroadCastDotComDotAu;
use Tekkenking\Swissecho\Routes\Sms\Gateways\Termii\Termii;
use Tekkenking\Swissecho\Routes\Sms\Gateways\Tnz\Tnz;
use Tekkenking\Swissecho\Routes\Sms\Gateways\Twilio\Twilio;
use Tekkenking\Swissecho\Routes\Sms\Gateways\Vonage\Vonage;
use Tekkenking\Swissecho\Routes\Sms\Gateways\Wirepick\Wirepick;
use Tekkenking\Swissecho\Routes\Voice\Gateways\Textngxyz\TextngxyzVoiceCall;
use Tekkenking\Swissecho\Routes\Whatsapp\Gateways\DirectWhatsapp\DirectWhatsapp;

return [

    'live'      =>  env('SWISSECHO_ENABLED', false),
    'sender'    =>  env('SWISSECHO_SENDER'),
    //Mask gateway credentials in the AfterSend event payload. Turn this off
    //only if you need the raw outbound request for debugging, and make sure
    //nothing logs or queues the event while it is off.
    'redact_secrets' => env('SWISSECHO_REDACT_SECRETS', true),

    'fake'      =>  env('SWISSECHO_FAKE', 'log'), //mail
    'fake_mail'      =>  env('SWISSECHO_FAKE_MAIL'),
    'route'     =>  env('SWISSECHO_ROUTE', 'sms'),

    //Applied to every gateway request. verify_tls should stay true: these
    //requests carry API keys, and some gateways carry an account password.
    //Turn it off only for a provider with a genuinely broken certificate,
    //and only while you chase them about it.
    'transport' => [
        'verify_tls'      => env('SWISSECHO_VERIFY_TLS', true),
        'timeout'         => env('SWISSECHO_TIMEOUT', 30),
        'connect_timeout' => env('SWISSECHO_CONNECT_TIMEOUT', 10),
    ],

    'routes_options'    =>  [
        'sms'           =>  [
            //The gateway used when the resolved place names none of its own.
            'gateway'          =>  env('SWISSECHO_SMS_GATEWAY', 'termii'),
            'default_place'    =>  env('SWISSECHO_DEFAULT_PLACE', null),
            'gateway_options'  =>  [
                'termii'        =>  [
                    'class'     =>  Termii::class,
                    'sender'    =>  env('TERMII_SENDER_ID'),

                    //The provider rejects a message with no sender, so a
                    //send with none configured anywhere stops with a clear
                    //error instead of going out with an empty one.
                    'requires_sender' => true,

                    //Optional, on any gateway: refuse a sender longer than
                    //this rather than letting the provider reject it. GSM
                    //allows 11 characters for an alphanumeric sender.
                    //'sender_max_length' => 11,
                    'channel'   =>  'dnd',
                    //Termii gives each account its own base URL, shown on the
                    //dashboard. Set TERMII_URL to yours; this is the shared one.
                    'url'       =>  env('TERMII_URL', 'https://api.ng.termii.com/api/sms/send'),
                    'auth'      =>  [
                        'api_key'   =>  env('TERMII_API_KEY')
                    ],
                    'webhook'   => [
                        'secret'    => env('TERMII_WEBHOOK_SECRET', env('TERMI_WEBHOOK_SECRET')),
                        'handle'    => 'webhook'
                    ]
                ],

                'routemobile'   =>  [
                    'class'     =>  RouteMobile::class,
                    'sender'    =>  env('ROUTEMOBILE_SENDER_ID'),
                    'requires_sender' => true,
                    'url'       =>  env('ROUTEMOBILE_URL'),
                    'auth'      =>  [
                        'username'  =>  env('ROUTEMOBILE_USERNAME'),
                        'password'  =>  env('ROUTEMOBILE_PASSWORD')
                    ]
                ],
                'smsbroadcast'  =>  [
                    'class' =>  SmsBroadCastDotComDotAu::class,
                    'requires_sender' => true,
                    'auth'  =>  [
                        'username'  =>  env('SMSBRC_DOTCOM_DOT_AU_USERNAME'),
                        'password'  =>  env('SMSBRC_DOTCOM_DOT_AU_PASSWORD'),
                    ],
                    'url'   =>  env('SMSBRC_DOTCOM_DOT_AU_URL')
                ],
                'tnz'  =>  [
                    'class' =>  Tnz::class,
                    //REST API v3.00. The token is the JWT auth token from
                    //the TNZ dashboard, sent as a Bearer token. TNZ_API_KEY
                    //is still read so an existing .env keeps its name, but
                    //its value must be a v3 token.
                    'auth'  =>  [
                        'token'   =>  env('TNZ_AUTH_TOKEN', env('TNZ_API_KEY'))
                    ],
                    'url'   =>  env('TNZ_URL', 'https://api.tnz.co.nz/api/v3.00/sms')
                ],
                'nigerianbulksms'   =>  [
                    'class' =>  Nigerianbulksms::class,
                    'auth'  =>  [
                        'username'  =>  env('NIGERIANBULKSMS_USERNAME'),
                        'password'  =>  env('NIGERIANBULKSMS_PASSWORD', env('NIGERIANBULKSM_PASSWORD')),
                    ],
                    'url'   =>  env('NIGERIANBULKSMS_URL', 'https://portal.nigeriabulksms.com/api/'),
                ],
                'montnets'        =>  [
                    'class'     =>  Montnets::class,
                    'url'       =>  env('MONTNETS_SMS_URL'),
                    'auth'      =>  [
                        'username'  =>  env('MONTNETS_SMS_USERNAME'),
                        'password'  =>  env('MONTNETS_SMS_PASSWORD'),
                    ]
                ],
                'wirepick' => [
                    'class' => Wirepick::class,
                    'url' => env('WIREPICK_SMS_URL'),
                    'client' => env('WIREPICK_SMS_CLIENT'),
                    'password' => env('WIREPICK_SMS_PASSWORD'),
                    'affiliate' => env('WIREPICK_SMS_AFFILIATE', env('WIREPICK_SMS_AFFLIATE')),
                ],
                //Twilio Programmable Messaging. One request per recipient.
                'twilio' => [
                    'class'       =>  Twilio::class,
                    'account_sid' =>  env('TWILIO_ACCOUNT_SID'),
                    'auth'        =>  [
                        'token'   =>  env('TWILIO_AUTH_TOKEN')
                    ],

                    //The default sender for this gateway: a Twilio number.
                    //Or leave it empty and name a Messaging Service, which
                    //picks the number itself and is used in its place. A
                    //sender set on the message, or supplied by the
                    //notifiable, wins over both.
                    'sender'                =>  env('TWILIO_FROM'),
                    'messaging_service_sid' =>  env('TWILIO_MESSAGING_SERVICE_SID'),

                    //Only to pin a proxy. Left empty, the documented
                    //Messages endpoint for the account is used.
                    'url'         =>  env('TWILIO_URL'),
                ],

                //Vonage SMS API (formerly Nexmo). One request per recipient.
                'vonage' => [
                    'class' =>  Vonage::class,
                    'url'   =>  env('VONAGE_URL', 'https://rest.nexmo.com/sms/json'),
                    //The default sender for this gateway. A sender set on
                    //the message, or supplied by the notifiable, wins.
                    'sender' =>  env('VONAGE_FROM'),
                    'auth'  =>  [
                        'api_key'    =>  env('VONAGE_API_KEY'),
                        'api_secret' =>  env('VONAGE_API_SECRET')
                    ]
                ],
            ],
            'places'  =>  [
                'nga'   =>  [
                    'gateway'   => 'nigerianbulksms',
                    'phonecode' =>  '234'
                ],
                'gha'   =>  [
                    'gateway'   => 'wirepick',
                    'phonecode' =>  '233'
                ],
                'ken'   =>  [
                    'gateway'  => 'wirepick',
                    'phonecode' => '254'
                ],
                'aus'   =>  [
                    'gateway'   => 'smsbroadcast',
                    'phonecode' =>  '61'
                ],
                'nzl'   =>  [
                    'gateway'   => 'tnz',
                    'phonecode' =>  '64'
                ]
            ]
        ],

        'slack' => [
            'auth'            => [
                'webhook' => env('SLACK_WEBHOOK_URL'),
                'token'   => env('SLACK_BOT_TOKEN'),
            ],
            'default_channel' => env('SLACK_DEFAULT_CHANNEL'),
            'url'             => env('SLACK_API_URL', 'https://slack.com/api/chat.postMessage'),
        ],

        'telegram' => [
            'auth'            => [
                'token' => env('TELEGRAM_BOT_TOKEN'),
            ],
            'default_chat_id' => env('TELEGRAM_DEFAULT_CHAT_ID'),
            'parse_mode'      => env('TELEGRAM_PARSE_MODE'), // HTML, MarkdownV2, etc.
            'url'             => env('TELEGRAM_API_URL'),
        ],

        'voice'  =>  [
            'gateway'           =>  env('SWISSECHO_VOICE_GATEWAY', 'textngxyz'),
            'default_place'     =>  env('SWISSECHO_DEFAULT_PLACE', null),
            'gateway_options'   =>  [
                'textngxyz'     =>  [
                    'class'     =>  TextngxyzVoiceCall::class,
                    'auth'      =>  [
                        'api_key'   =>  env('TEXTNGXYZ_API_KEY')
                    ],
                    'url'       =>  'https://api.textng.xyz/voice-otp/',
                    'repeat_times'  =>  2
                ]
            ],
            'places'  =>  [
                'nga'   =>  [
                    'gateway'   => 'textngxyz',
                    'phonecode' =>  '234'
                ]
            ]
        ],

        'whatsapp'  =>  [

            //SWISSECHO_ROUTE_GATEWAY is kept as a fallback: it only ever
            //appeared in this block, so it is the one route it could have
            //been meant for.
            'gateway'        => env('SWISSECHO_WHATSAPP_GATEWAY', env('SWISSECHO_ROUTE_GATEWAY', 'directwhatsapp')),
            'default_place'  => env('SWISSECHO_DEFAULT_PLACE', null),

            'gateway_options'  =>  [
                //WhatsApp Cloud API - Meta's own endpoint, no reseller.
                //Create the app and the number at developers.facebook.com,
                //then set the phone number id and a system user access token.
                'directwhatsapp' => [
                    'class'           =>  DirectWhatsapp::class,

                    //Leave 'url' empty to build the documented endpoint,
                    //https://graph.facebook.com/{version}/{phone-number-id}/messages
                    //Set it only to pin a proxy or a different host.
                    'url'             =>  env('WHATSAPP_CLOUD_URL'),
                    'api_host'        =>  env('WHATSAPP_CLOUD_HOST', 'https://graph.facebook.com'),
                    'api_version'     =>  env('WHATSAPP_CLOUD_API_VERSION', 'v21.0'),
                    'phone_number_id' =>  env('WHATSAPP_PHONE_NUMBER_ID'),

                    //Whether WhatsApp renders a preview card for a link in
                    //the message body.
                    'preview_url'     =>  env('WHATSAPP_PREVIEW_URL', false),

                    'auth'  =>  [
                        'access_token'  =>  env('WHATSAPP_ACCESS_TOKEN')
                    ],

                    //Free-form text only reaches a user inside the 24 hour
                    //customer service window. Outside it WhatsApp requires
                    //an approved template: name one here and every send uses
                    //it, with the message body as its single body parameter.
                    'template'  =>  [
                        'name'      =>  env('WHATSAPP_TEMPLATE_NAME'),
                        'language'  =>  env('WHATSAPP_TEMPLATE_LANGUAGE', 'en_US')
                    ]
                ]
            ],

            'places'    =>  [
                //No gateway named: the route's default above applies.
                'nga'   =>  [
                    'phonecode' =>  '+234'
                ]
            ]

        ],

    ]

];
