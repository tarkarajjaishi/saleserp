/*global $, document, Chart, LINECHART, data, options, window*/
$(document).ready(function () {
    $('nav.side-navbar').addClass('shrink');

    'use strict';

    // ------------------------------------------------------- //
    // full screen button
    // ------------------------------------------------------ //

    function toggleFullscreen(elem) {
        elem = elem || document.documentElement;
        if (!document.fullscreenElement && !document.mozFullScreenElement && !document.webkitFullscreenElement && !document.msFullscreenElement) {
            if (elem.requestFullscreen) {
                elem.requestFullscreen();
            } else if (elem.msRequestFullscreen) {
                elem.msRequestFullscreen();
            } else if (elem.mozRequestFullScreen) {
                elem.mozRequestFullScreen();
            } else if (elem.webkitRequestFullscreen) {
                elem.webkitRequestFullscreen(Element.ALLOW_KEYBOARD_INPUT);
            }
        }
        else {
            if (document.exitFullscreen) {
                document.exitFullscreen();
            } else if (document.msExitFullscreen) {
                document.msExitFullscreen();
            } else if (document.mozCancelFullScreen) {
                document.mozCancelFullScreen();
            } else if (document.webkitExitFullscreen) {
                document.webkitExitFullscreen();
            }
        }
    }

    if(('#btnFullscreen').length > 0) {
        document.getElementById('btnFullscreen').addEventListener('click', function() {
            toggleFullscreen();
        });
    }

    //Custom select
    $('select').selectpicker();

    $('[data-toggle="tooltip"]').tooltip();

    // Main Template Color
    var brandPrimary = '#33b35a';

    // ------------------------------------------------------- //
    // Side Navbar Functionality
    // ------------------------------------------------------ //
    if (!$('body').hasClass('core-ux-page')) {
        var sidebar = $('nav.side-navbar');
        var page = $('.page');
        var toggle = $('#toggle-btn');
        var wasDesktop = $(window).outerWidth() > 1199;
        // The old "layout" value was saved in reverse by layout-custom.js.
        var sidebarLayoutKey = 'salepro_sidebar_layout_v2';

        function setSidebarOpen(open) {
            var desktop = $(window).outerWidth() > 1199;
            sidebar.toggleClass('shrink', !open);
            page.toggleClass('active', desktop && !open);
            page.toggleClass('active-sm', !desktop && open);
            toggle.attr('aria-expanded', String(open));
            sidebar.attr('aria-hidden', String(!open));
        }

        function restoreSidebar() {
            var desktop = $(window).outerWidth() > 1199;
            setSidebarOpen(desktop && !$('body').hasClass('pos-page') && localStorage.getItem(sidebarLayoutKey) !== 'shrink');
            if (desktop) {
                sidebar.children('.close').remove();
            } else if (!sidebar.children('.close').length) {
                sidebar.append('<span class="close"><i class="dripicons-cross"></i></span>');
            }
        }

        restoreSidebar();
        $('#toggle-btn').on('click', function (e) {
            e.preventDefault();
            var open = sidebar.hasClass('shrink');
            setSidebarOpen(open);
            if ($(window).outerWidth() > 1199) {
                localStorage.setItem(sidebarLayoutKey, open ? 'wide' : 'shrink');
            }
        });
        $(document).on('click', 'nav.side-navbar .close', function(){
            setSidebarOpen(false);
        });
        $(window).on('resize', function () {
            var desktop = $(window).outerWidth() > 1199;
            if (desktop !== wasDesktop) {
                wasDesktop = desktop;
                restoreSidebar();
            }
        });
    }

    // ------------------------------------------------------- //
    // Header Dropdown / Right Sidebar
    // ------------------------------------------------------ //
    $(document).on('click', 'header .dropdown-item', function(){
        $('.right-sidebar.open').removeClass('open');
        $(this).siblings('.right-sidebar').addClass('open');
    });

    $(document).on('click', function(event){
        if (!$(event.target).closest('header .dropdown-item, .right-sidebar').length) {
            $('.right-sidebar.open').removeClass('open');
        }
    });


    // ------------------------------------------------------- //
    // Login  form validation
    // ------------------------------------------------------ //
    $('#login-form').validate({
        messages: {
            loginUsername: 'please enter your username',
            loginPassword: 'please enter your password'
        }
    });

    // ------------------------------------------------------- //
    // Register form validation
    // ------------------------------------------------------ //
    $('#register-form').validate({
        messages: {
            registerUsername: 'please enter your first name',
            registerEmail: 'please enter a vaild Email Address',
            registerPassword: 'please enter your password'
        }
    });

    // ------------------------------------------------------- //
    // External links to new window
    // ------------------------------------------------------ //

    $('.external').on('click', function (e) {

        e.preventDefault();
        window.open($(this).attr("href"));
    });

    // ------------------------------------------------------ //
    // For demo purposes, can be deleted
    // ------------------------------------------------------ //

    var stylesheet = $('link#theme-stylesheet');
    $( "<link id='new-stylesheet' rel='stylesheet'>" ).insertAfter(stylesheet);
    var alternateColour = $('link#new-stylesheet');

    if ($.cookie("theme_csspath")) {
        alternateColour.attr("href", $.cookie("theme_csspath"));
    }

    $('.periods li').on('click', function(){
        $('.decade-select').addClass('hidden');
        $('.month-select').removeClass('hidden');
        $('.year-select').removeClass('hidden');
    });

    $('.periods li:nth-child(5)').on('click', function(){
        $('.decade-select').removeClass('hidden');
        $('.month-select').addClass('hidden');
        $('.year-select').addClass('hidden');
    });

    $('.periods li:nth-child(3), .periods li:nth-child(4)').on('click', function(){
        $('.decade-select').addClass('hidden');
        $('.month-select').addClass('hidden');
        $('.year-select').removeClass('hidden');
    });

});
