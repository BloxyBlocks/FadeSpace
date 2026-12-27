import Alpine from 'alpinejs';
import bookingApp from './booking/booking-app.js';
import myAppointmentsApp from './booking/appointments-app.js';

window.Alpine = Alpine;
Alpine.data('bookingApp', bookingApp);
Alpine.data('myAppointmentsApp', myAppointmentsApp);
Alpine.start();
