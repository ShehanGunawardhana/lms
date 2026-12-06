import './bootstrap';
import './pwa-push';
import { Html5Qrcode } from 'html5-qrcode';
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

window.Html5Qrcode = Html5Qrcode;
window.Chart = Chart;
