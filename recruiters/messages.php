<?php

// Messages page. The conversation list and chat panel are drawn by render_chat_page()
// in public/recruitment_views.php. Data comes from $_SESSION["messageData"] (set in view.php).

if (($_GET["page"] ?? "") === "messages") {
    render_chat_page($_SESSION["messageData"] ?? ["conversations" => [], "selected" => null], "recruiters.php");
}