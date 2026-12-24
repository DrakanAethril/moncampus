/*
 * The entrypoint of Sébastien's own public course page (templates/online_course/sebastien/), in place
 * of `app`: its design shares nothing with the platform's, and its visitors have no account.
 */
import { Application } from '@hotwired/stimulus';
import SebastienCoursesController from './controllers/sebastien_courses_controller.js';
// What every page of the site does for the retired /campus-app/ (see the header of that module).
import './web_app/retired_campus_app.js';

Application.start().register('sebastien-courses', SebastienCoursesController);
