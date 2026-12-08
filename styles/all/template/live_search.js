(function ($) {
    if (typeof LIVE_SEARCH_NO_RESULTS !== 'undefined') {
        $.fn.autocomplete_ls.defaults.noResultsText = LIVE_SEARCH_NO_RESULTS;
    }

    function initEye() {
        var $eye = $('#livesearch-eye');
        if (!$eye.length) {
            return;
        }

        var $btn = $('#livesearch_btn');
        var $panel = $('#livesearch');
        var $icon = $eye.find('i');
        // Versioned key: the pre-4.0 extension stored its own state under
        // '_eye_ls_eye', so a new key keeps the panel visible after upgrade.
        var key = '_eye_ls_eye_4';
        var visible = true;

        try {
            visible = localStorage.getItem(key) !== '0';
        } catch (e) {}

        function render() {
            $btn.toggle(visible);
            if (!visible) {
                $panel.hide();
            }
            $icon.toggleClass('fa-eye', visible)
                .toggleClass('fa-eye-slash', !visible);
            $eye.attr('aria-pressed', visible ? 'true' : 'false')
                .attr('title', visible ? LIVE_SEARCH_EYE_BUTTON_CLOSE_T : LIVE_SEARCH_EYE_BUTTON_OPEN_T)
                .attr('aria-label', visible ? LIVE_SEARCH_EYE_BUTTON_CLOSE_T : LIVE_SEARCH_EYE_BUTTON_OPEN_T);
        }

        $eye.on('click', function () {
            visible = !visible;
            try {
                localStorage.setItem(key, visible ? '1' : '0');
            } catch (e) {}
            render();
        });

        render();
    }

    //****show-hide button update*****

    $().ready(function () {
        initEye();
       // showHideliveSearch();
        $(".livesearch-btn").hoverIntent(function ()
        {
            $('.livesearch-btn').fadeOut("slow");
            $('.livesearch').fadeIn("slow");
        });

        $('.livesearch-btn-close').on('click', function (e) {
            $('.forum-live-search').val("");
            $('.topic-live-search').val("");
            $('.user-live-search').val("");
            $('.livesearch-btn').fadeIn("slow");
            $('.livesearch').fadeOut("slow");
            $('.acResults').fadeOut("slow");
        });

        $(document).click(function (event) {
            if ($(event.target).closest(".user-handle").length || $(event.target).closest(".acResults").length || $(event.target).closest(".user-live-search").length || $(event.target).closest("#livesearch").length ) return;
            $(".user-handle").hide("slow");
            $(".acResults").hide("slow");
            event.stopPropagation();
        });


        $(".user-live-search").on('keyup', function (e) {
            $('.user-handle').hide();
        });

        //live search forum
        $(".forum-live-search").autocomplete_ls(
		    {
		        url: U_FORUM_LS_PATH,
		        sortResults: false,
		        width: 600,
		        maxItemsToShow: maxItemsToShow_forum,
		        selectFirst: true,
		        minChars: minChars_forum,
                hideAfterSelect:LIVE_SEARCH_HIDE_AFTER_SELECT,

		        showResult: function (value, data) {
		            return $('<span>').append(hilight(value, $(".forum-live-search").val()));
		        },
		        onItemSelect: function (item) {
		            goto_forum(item);
		        },

		    });

        //live search topic
        $(".topic-live-search").autocomplete_ls(
		    {
		        url: U_TOPIC_LS_PATH,
		        sortResults: false,
		        width: 600,
		        maxItemsToShow: maxItemsToShow_topic,
		        selectFirst: true,
		        minChars: minChars_topic,
                hideAfterSelect:LIVE_SEARCH_HIDE_AFTER_SELECT,

		        showResult: function (value, data) {
		            return $('<span>').append(
		                hilight(value, $(".topic-live-search").val()),
		                hilight(data[2], '')
		            );
		        },
		        onItemSelect: function (item) {
		            goto_topic(item);
		        }
		    });

        //Leave search user
        $(".user-live-search").autocomplete_ls({
            url: U_USER_LS_PATH,
            selectFirst: true,
            minChars: minChars_user,
            maxItemsToShow: maxItemsToShow_user,

            showResult: function (value, data) {
                return hilight(value, $(".user-live-search").val()) ;
            },
            onFinish: function (item) {
                goto_user(item);
            }
        });

        //Leave search user pm
        $(".user-live-search_pm").autocomplete_ls({
            url: U_USER_PM_LS_PATH,
            selectFirst: true,
            minChars: minChars_user,
            maxItemsToShow: maxItemsToShow_user,
           fixedPos:false,
            showResult: function (value, data) {
                return hilight(value, $(".user-live-search_pm").val()) ;
          },
            onItemSelect: function (item) {
                goto_user_pm(item);
            }
        });
        //Live search similar topic during new topic

        if (S_SIMILARTOPIC_SHOW)
        {
            var new_topic = $('.ls-similartopics').next().find('input[name=subject]');
            $(new_topic).attr('autocomplete', 'off').css('padding-left', '2px');
            $('.ls-similartopics').next().find('input[name=subject]').autocomplete_ls({
 		            url: U_SIMILARTOPIC_LS_PATH,
		            sortResults: false,
		            width: 600,
		            maxItemsToShow: maxItemsToShow_topic,
		            selectFirst: true,
		            minChars: minChars_topic,
                    fixedPos:false,
                    hideAfterSelect:LIVE_SEARCH_HIDE_AFTER_SELECT,

		            showResult: function (value, data) {
		                return $('<span>').append(hilight(value, $('.ls-similartopics').next().find('input[name=subject]').val()));
		            },
		            onItemSelect: function (item) {
		                goto_topic(item);
		            }
            });

        }

        if (S_LIVESEARCH_MCP)
        {
            initMcpLiveSearch();
        }



    });


    /**
     * Render a value as DOM nodes, wrapping the matches of "term" in <strong>.
     *
     * The server escapes user input with htmlspecialchars() before storing it,
     * so the entities have to be decoded first. The result is built from text
     * nodes and <strong> elements instead of an HTML string, which keeps the
     * autocomplete dropdown safe even if unescaped markup ever reaches the
     * JSON response.
     *
     * @param {*} value
     * @param {*} term
     * @return {DocumentFragment}
     */
    function hilight(value, term) {
        var text = $.Autocompleter.decodeEntities(value);
        var fragment = document.createDocumentFragment();
        var position = 0;
        var match;

        term = String(term === undefined || term === null ? '' : term);
        if (term === '') {
            fragment.appendChild(document.createTextNode(text));
            return fragment;
        }

        var pattern = term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        var regex = new RegExp('(' + pattern + ')', 'gi');

        while ((match = regex.exec(text)) !== null) {
            if (match.index > position) {
                fragment.appendChild(document.createTextNode(text.slice(position, match.index)));
            }
            fragment.appendChild($('<strong>').text(match[1]).get(0));
            position = match.index + match[1].length;

            // Guard against an empty match, which would loop forever.
            if (match[1].length === 0) {
                regex.lastIndex++;
            }
        }

        if (position < text.length) {
            fragment.appendChild(document.createTextNode(text.slice(position)));
        }

        return fragment;
    }
    function goto_forum(item) {
        var f = item.data[0];
        if (f)
        {
            $(".forum-live-search").val('');
            var wnd = LIVE_SEARCH_SHOW_IN_NEW_WINDOW ? '_blank' : '_parent';
            var forum_link = U_FORUM_REDIRECT.indexOf("?sid=") >-1  ? '&f=' + f : '?f=' + f;
            window.open(U_FORUM_REDIRECT + forum_link, wnd);
        }
        return false;
    }

    function goto_topic(item) {
        var t = item.data[0];
        var f = item.data[1];
        if (t) {
            $(".topic-live-search").val('');
            var wnd = LIVE_SEARCH_SHOW_IN_NEW_WINDOW ? '_blank' : '_parent';
            var topicLink = S_CANONICAL_TOPIC_TYPE ? 'f=' + f + '&t=' + t :  't=' + t;
            if (U_TOPIC_REDIRECT.indexOf("?sid=") >-1 ) topicLink = "&" + topicLink
            else topicLink = "?" + topicLink
            window.open(U_TOPIC_REDIRECT + topicLink, wnd);
        }
        return false;
    }
    function goto_user(item) {
        if (!item) {
            return false;
        }

        var user_id = item.data[0];
        var position = $(".user-live-search").position();
        $('.user-handle').css({
            'top': (position.top + 9) + 'px',
            'left': position.left + 'px'
        }).show();

        var $contacts = $('.ls-contacts').empty();
        var contacts = item.data.slice(1);
        var $row = null;

        for (var i = 0; i < contacts.length; i++) {
            var contact = contacts[i];
            if (!$.isArray(contact) || contact.length < 3) {
                continue;
            }

            var contact_name = String(contact[0]);
            var contact_desc = String(contact[1]);
            var contact_url = String(contact[2]);
            var class_contact = contact_name === 'profile'
                ? 'live_search_contact-icon icon fa-user fa-fw'
                : 'live_search_contact-icon contact-icon ' + contact_name + '-icon';

            if (i % 4 === 0) {
                $row = $('<div>');
                $contacts.append($row);
            }

            var $link = $('<a>')
                .attr('href', contact_url)
                .attr('title', contact_desc);

            if (i % 4 === 3 || i === contacts.length - 1) {
                $link.addClass('last-cell');
            }
            if (contact_name === 'jabber') {
                $link.on('click', function (e) {
                    e.preventDefault();
                    popup(this.href, 750, 320);
                });
            }
            if (contact_url.indexOf('http') === 0) {
                $link.attr('target', '_blank');
            }

            $link.append($('<span>').addClass(class_contact));
            $row.append($link);
        }

        $('.topics-live-search-board').off('click.livesearch').on('click.livesearch', function (e) {
            e.preventDefault();
            window.location = U_USERTOPIC_LS_PATH + '0/0/' + user_id;
        });
        $('.topics-live-search-forum').off('click.livesearch').on('click.livesearch', function (e) {
            e.preventDefault();
            window.location = U_USERTOPIC_LS_PATH + S_FORUM_ID + '/0/' + user_id;
        });
        $('.posts-live-search-board').off('click.livesearch').on('click.livesearch', function (e) {
            e.preventDefault();
            window.location = U_USERPOST_LS_PATH + '0/0/' + user_id;
        });
        $('.posts-live-search-forum').off('click.livesearch').on('click.livesearch', function (e) {
            e.preventDefault();
            window.location = U_USERPOST_LS_PATH + S_FORUM_ID + '/0/' + user_id;
        });
        $('.posts-live-search-topic').off('click.livesearch').on('click.livesearch', function (e) {
            e.preventDefault();
            window.location = U_USERPOST_LS_PATH + S_FORUM_ID + '/' + S_TOPIC_ID + '/' + user_id;
        });

        return false;
    }

    function  goto_user_pm(item) {
        if (item == null || item.value == null || item.value == undefined) return;
        	var old_value = $("#username_list").val();
			var user = $.Autocompleter.decodeEntities(item.value);
			var new_value = (old_value)? old_value+'\n'+user : user;
			$("#username_list").val(new_value);

    }

    //MCP Livesearch

    function initMcpLiveSearch()
    {
            if (MCP_POST_DETAILS)
            {
              $("input[name='username']").addClass("inputbox search").attr({type: "search", placeholder: L_LIVESEARCH_USER_TXT, title: L_LIVESEARCH_USER_T, autocomplete:"off"});
                var elem = $("input[name='username']");
                var txtArea = null;
                mcp_user_search(elem, txtArea)
            }
            if (MCP_USER_NOTES)
            {
              $("#username").addClass("inputbox search").attr({type: "search", placeholder: L_LIVESEARCH_USER_TXT, title: L_LIVESEARCH_USER_T, autocomplete:"off"});
                var elem = $("input[name='username']");
                var txtArea = null;
                mcp_user_search(elem, txtArea)
            }
            if (MCP_BAN)
            {
                var elem = $("#usersearch_ls");
                var txtArea = $("#ban");
                mcp_user_search(elem, txtArea)
            }
            if (MCP_TOPIC_VIEW)
            {
                var elem = $("#topicsearch_ls");
                var totopicElem = $("#to_topic_id");

                mcp_topic_search(elem, totopicElem);
            }
            if (MCP_TOPIC_VIEW || MCP_TOPIC_MOVE)
            {
                var elem = $("#forumsearch_ls");
                var cbo = $("select[name='to_forum_id']");
                forum_search(elem, cbo);
            }
    }


    function mcp_user_search(elem, txtarea)
    {
        $(elem).autocomplete_ls(
        {
            url: U_USER_LS_PATH,
            sortResults: false,
            width: 600,
            maxItemsToShow: LIVE_SEARCH_MAX_ITEMS_TO_SHOW_MCP,
            selectFirst: true,
            fixedPos:false,
            minChars: LIVE_SEARCH_MIN_NUM_SYMBLOLS_USER_MCP,
            showResult: function (value, data) {
                return $('<span>').append(hilight(value, $(elem).val()));
            },
            onItemSelect: function (item) {
                if(txtarea !=null)
                    add_user_to_textarea(item, txtarea);
            },

        });

    }

    function mcp_topic_search(elem, totopicElem)
    {
        $(elem).autocomplete_ls(
        {
		        url: U_TOPIC_LS_PATH,
		        sortResults: false,
		        width: 600,
		        maxItemsToShow: maxItemsToShow_topic,
		        selectFirst: true,
                fixedPos:false,
		        minChars: minChars_topic,

		        showResult: function (value, data) {
		            return $('<span>').append(
		                hilight(value, $(elem).val()),
		                hilight(data[2], '')
		            );
		        },
		        onItemSelect: function (item) {
                    if(totopicElem !=null)
                    {
                        $(totopicElem).val(item.data[0]);
                        var dl = $(totopicElem).parent().parent();
                        var dds = $(dl).find("dd");
                        if($(dds).length >1)
                        {
                            $(dds).last().remove();

                        }
                        var topicLink = S_CANONICAL_TOPIC_TYPE ? '?f=' + item.data[1] + '&t=' + item.data[0] :  '?t=' + item.data[0];
                        var $dd = $('<dd>').append(
                            document.createTextNode(L_LIVE_SEARCH_YOU_SELECTED_TOPIC + item.data[0] + ': '),
                            $('<a>').attr('href', './viewtopic.php' + topicLink).append(hilight(item.value, ''), document.createTextNode('.'))
                        );
                        $(dl).append($dd);
                    }
		            //goto_topic(item);
		        }

        });

    }

    function forum_search(elem, cbo)
    {
        var options = {
            url: U_FORUM_LS_PATH,
            sortResults: false,
            width: 600,
            maxItemsToShow: maxItemsToShow_forum,
            selectFirst: true,
            minChars: minChars_forum,
            fixedPos:false,
            showResult: function (value, data) {
                return $('<span>').append(hilight(value, $(elem).val()));
            },
            onItemSelect: function (item) {
                select_combo(item, cbo);
            }
        };

        // Only offer the destinations that can be selected in the dialog.
        if ($(cbo).length)
        {
            var forum_ids = [];
            $(cbo).find('option').each(function () {
                if (!this.disabled)
                {
                    forum_ids.push(this.value);
                }
            });
            options.extraParams = { forum_ids: forum_ids.join(',') };
        }

        $(elem).autocomplete_ls(options);
    }


    function select_combo(item, cbo)
    {
       var value = String(item.data[0]);
       $(cbo).find('option').filter(function () {
           return this.value === value;
       }).attr('selected', 'selected');
    }

    function add_user_to_textarea(item, txtarea)
    {
        var user = $.Autocompleter.decodeEntities(item.value);
        var new_val = $.trim( $(txtarea).val());
        if (new_val.indexOf(user) <0)
        {
            if (new_val != ''  )
                new_val = new_val + '\n';
            new_val = new_val + user;
        }
        $(txtarea).val(new_val);
    }



})(jQuery);                                                                 // Avoid conflicts with other libraries


