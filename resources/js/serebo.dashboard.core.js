// import _ from 'lodash';
// window._ = _;
window.Helpers.initCustomOptionCheck(); 
import jQuery from 'jquery';
window.jQuery = window.$ = jQuery;
import * as Popper from '@popperjs/core';
window.Popper = Popper;
import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap;
import { Notyf } from 'notyf';
import 'notyf/notyf.min.css';
const notyf = new Notyf({
    duration: 10000,
    position: { x: 'right', y: 'top' },
    dismissible: true,
    types: [
        {
            type: 'warning',
            background: 'orange',
            icon: {
                className: 'fas fa-exclamation-triangle',
                tagName: 'i',
                color: '#fff'
            }
        },
        {
            type: 'info',
            background: 'blue',
            icon: {
                className: 'fas fa-info-circle',
                tagName: 'i',
                color: '#fff'
            }
        }
    ]
});
window.notyf = notyf;