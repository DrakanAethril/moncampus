/*
 * The entrypoint of a feedback's public page (templates/feedback/public.html.twig), in place of `app`:
 * a whole room scans the QR code within the same minute, on the same Wi-Fi, and needs nothing of
 * the platform - assets/quiz_live_phone.js measured what `app` costs there. No deployment notice
 * either: between the first question and « Envoyer », this page asks the network for nothing.
 */
import { Application } from '@hotwired/stimulus';
import FeedbackRespondController from './controllers/feedback_respond_controller.js';
// What every page of the site does for the retired /campus-app/ (see the header of that module).
import './web_app/retired_campus_app.js';

Application.start().register('feedback-respond', FeedbackRespondController);
