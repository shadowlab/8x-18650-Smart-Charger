<?php
if (isset($_FILES['file']['tmp_name'])) {
    $tempFileName = date("his");
    if (file_exists($_FILES['file']['tmp_name']))
    {
        if (!move_uploaded_file($_FILES['file']['tmp_name'], "../upload/$tempFileName.jpg"))
        {
            echo "E1"; // ERROR: File move failed
        } else {
            echo $tempFileName;
        }
    } else {
        echo "E2"; // ERROR: File not found
    }
} else {
    
    echo "E3"; // ERROR: No file to upload
}
