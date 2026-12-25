/*
 * The entrypoint of Sébastien's own public course page (templates/online_course/sebastien/), in place
 * of `app`: its design shares nothing with the platform's, and its visitors have no account. Its
 * quiz adds to it (./sebastien_quiz.js).
 */
import { Application } from '@hotwired/stimulus';
import ConfirmSubmitController from './controllers/confirm_submit_controller.js';
import OnlineCoursePlayerController from './controllers/online_course_player_controller.js';
import SebastienCoursesController from './controllers/sebastien_courses_controller.js';
// What every page of the site does for the retired /campus-app/ (see the header of that module).
import './web_app/retired_campus_app.js';

const application = Application.start();
application.register('confirm-submit', ConfirmSubmitController);
application.register('online-course-player', OnlineCoursePlayerController);
application.register('sebastien-courses', SebastienCoursesController);

export default application;
