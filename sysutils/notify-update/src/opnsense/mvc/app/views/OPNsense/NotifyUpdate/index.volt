{#

Copyright (C) 2026 Brendan Davidson
All rights reserved.

Redistribution and use in source and binary forms, with or without modification,
are permitted provided that the following conditions are met:

1.  Redistributions of source code must retain the above copyright notice,
this list of conditions and the following disclaimer.

2.  Redistributions in binary form must reproduce the above copyright notice,
this list of conditions and the following disclaimer in the documentation
and/or other materials provided with the distribution.

THIS SOFTWARE IS PROVIDED "AS IS" AND ANY EXPRESS OR IMPLIED WARRANTIES,
INCLUDING, BUT NOT LIMITED TO, THE IMPLIED WARRANTIES OF MERCHANTABILITY
AND FITNESS FOR A PARTICULAR PURPOSE ARE DISCLAIMED. IN NO EVENT SHALL THE
AUTHOR BE LIABLE FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY,
OR CONSEQUENTIAL DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF
SUBSTITUTE GOODS OR SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS
INTERRUPTION) HOWEVER CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN
CONTRACT, STRICT LIABILITY, OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE)
ARISING IN ANY WAY OUT OF THE USE OF THIS SOFTWARE, EVEN IF ADVISED OF THE
POSSIBILITY OF SUCH DAMAGE.

#}

<script>
    function showResult(status, message) {
        $("#responseMsg")
            .removeClass("hidden alert-info alert-success alert-danger")
            .addClass(status === "error" ? "alert-danger" : "alert-info")
            .text(message || "");
    }

    $( document ).ready(function() {
        mapDataToFormUI({'frm_GeneralSettings': "/api/notifyupdate/settings/get"});

        $("#saveAct").click(function() {
            saveFormToEndpoint("/api/notifyupdate/settings/set", 'frm_GeneralSettings', function() {
                showResult("ok", "{{ lang._('Settings saved.') }}");
            });
        });

        $("#testAct").on("click", function() {
            const button = $(this);
            button.prop("disabled", true);
            $.post(button.data("endpoint"))
                .done(function(data) {
                    showResult(data['status'], data['message']);
                })
                .fail(function() {
                    showResult("error", "{{ lang._('The action could not be completed.') }}");
                })
                .always(function() {
                    button.prop("disabled", false);
                });
        });
    });
</script>

<div class="alert hidden" role="alert" id="responseMsg"></div>

<div class="col-md-12">
    {{ partial("layout_partials/base_form", ['fields': generalForm, 'id': 'frm_GeneralSettings']) }}
</div>

<div class="col-md-12">
    <button class="btn btn-primary" id="saveAct" type="button"><b>{{ lang._('Save') }}</b></button>
    <button class="btn btn-default" id="testAct" data-endpoint="/api/notifyupdate/service/test" type="button">{{ lang._('Send test event') }}</button>
</div>

<div class="col-md-12">
    <p class="help-block">
        {{ lang._('Scheduling: go to System > Settings > Cron and add a job selecting "Notify firmware update check".') }}
        {{ lang._('The test action uses the saved settings, so save first.') }}
    </p>
</div>
