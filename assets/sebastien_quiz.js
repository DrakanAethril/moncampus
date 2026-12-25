/*
 * The entrypoint of the quiz on Sébastien's own public course page: that page's, and the controllers
 * of every question type (templates/quiz/_question_take_attributes.html.twig).
 */
import application from './sebastien_courses.js';
import QuizApparierTakeController from './controllers/quiz_apparier_take_controller.js';
import QuizBlanksTakeController from './controllers/quiz_blanks_take_controller.js';
import QuizLegendeTakeController from './controllers/quiz_legende_take_controller.js';
import QuizReorderController from './controllers/quiz_reorder_controller.js';
import QuizZoneTakeController from './controllers/quiz_zone_take_controller.js';
import SebastienQuizController from './controllers/sebastien_quiz_controller.js';

application.register('quiz-apparier-take', QuizApparierTakeController);
application.register('quiz-blanks-take', QuizBlanksTakeController);
application.register('quiz-legende-take', QuizLegendeTakeController);
application.register('quiz-reorder', QuizReorderController);
application.register('quiz-zone-take', QuizZoneTakeController);
application.register('sebastien-quiz', SebastienQuizController);
