# POS Crown1 - Implementation Guide

## 🎯 What Was Implemented

A complete single-page customization flow for your POS system where customers can:
1. Select crystal variant (60/120/180 stones)
2. Choose tudung color (7 colors)
3. Distribute crystals across 7 types
4. Add to cart with real-time validation

## 📋 Files Modified

### 1. schema.sql
- Added `crystals` table for storing crystal types with images
- Inserted 7 crystal records

### 2. index.php
- **Complete redesign** with new 3-step flow
- Removed old product grid
- Added variant selection with pricing
- Added color selection with visual swatches
- Added crystal distribution with images
- Added real-time validation and progress tracking
- All messages in English

### 3. cart.php
- No changes needed (already supports custom items)

## 🚀 How to Deploy

### Step 1: Update Database
Run this SQL in your phpMyAdmin or MySQL client:

```sql
USE event_order;

CREATE TABLE IF NOT EXISTS crystals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    image_path VARCHAR(255) DEFAULT NULL,
    description TEXT,
    display_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO crystals (name, image_path, description, display_order) VALUES
('Crystal 1', 'uploads/crystal1.jpg', 'Premium crystal type 1', 1),
('Crystal 2', 'uploads/crystal2.jpg', 'Premium crystal type 2', 2),
('Crystal 3', 'uploads/crystal3.jpg', 'Premium crystal type 3', 3),
('Crystal 4', 'uploads/crystal4.jpg', 'Premium crystal type 4', 4),
('Crystal 5', 'uploads/crystal5.jpg', 'Premium crystal type 5', 5),
('Crystal 6', 'uploads/crystal6.jpg', 'Premium crystal type 6', 6),
('Crystal 7', 'uploads/crystal7.jpg', 'Premium crystal type 7', 7);
```

### Step 2: Upload Crystal Images
1. Prepare 7 crystal images (any format: jpg, png, etc.)
2. Upload them to the `uploads/` folder
3. Name them: `crystal1.jpg`, `crystal2.jpg`, `crystal3.jpg`, etc.
4. Recommended size: 100x100px or larger (will be displayed at 50x50px)

**Note:** If images are not found, the system will show colored placeholder SVGs automatically.

### Step 3: Test the Application
1. Open: `http://localhost/pos_crown1/index.php`
2. Follow the 3-step process
3. Verify all validations work

## 🎨 Features Implemented

### Variant Selection
- 3 options: 60, 120, 180 stones
- Prices: RM90, RM140, RM200
- Visual cards with hover effects

### Color Selection
- 7 colors: Black, Navy, Maroon, Pink, Purple, Green, Beige
- Color swatches for visual reference
- Click to select

### Crystal Distribution
- 7 crystal types with images
- Number input for each type
- Real-time total calculation
- Progress bar with color coding:
  - **Grey**: Under required amount
  - **Green**: Exact match (ready to add)
  - **Red**: Over required amount

### Validation
- **Under limit**: Button disabled (grey)
- **Exact match**: Button enabled (green)
- **Over limit**: Modal popup with error message
- All messages in English

### Mobile Responsive
- Works on all screen sizes
- Touch-friendly interface
- Optimized layout for mobile devices

## 📱 User Flow

```
1. User visits index.php
   ↓
2. Selects variant (60/120/180 stones)
   ↓
3. Color selection section appears
   ↓
4. Selects color
   ↓
5. Crystal distribution section appears
   ↓
6. Distributes crystals across 7 types
   ↓
7. Progress bar shows real-time total
   ↓
8. When total matches variant, "Add to Cart" button becomes active
   ↓
9. Clicks "Add to Cart"
   ↓
10. Redirected to cart.php with item added
```

## ⚠️ Validation Messages

### When total > required:
```
⚠️ Too Many Crystals
You have selected MORE stones than required. 
Please reduce to exactly [X] stones. 
Currently selected: [Y] stones.
```

### When total < required:
```
⚠️ Not Enough Crystals
You need [X] more stone(s) to complete your selection. 
Currently selected: [Y] / [Z] stones.
```

## 🔧 Customization Options

### Change Crystal Names
Edit the database:
```sql
UPDATE crystals SET name = 'Your Crystal Name' WHERE id = 1;
```

### Change Prices
Edit `index.php` line ~24:
```php
$variant_prices = [60 => 90.00, 120 => 140.00, 180 => 200.00];
```

### Add More Colors
Edit `index.php` around line ~300:
```php
$colors = [
    'Black' => '#000000',
    'Navy' => '#000080',
    // Add more colors here
];
```

### Change Crystal Images
1. Upload new images to `uploads/` folder
2. Update database:
```sql
UPDATE crystals SET image_path = 'uploads/your_image.jpg' WHERE id = 1;
```

## 📊 Database Structure

### crystals table
```
id              INT (Primary Key, Auto Increment)
name            VARCHAR(100) - Crystal name
image_path      VARCHAR(255) - Path to image file
description     TEXT - Optional description
display_order   INT - Order to display (1-7)
created_at      TIMESTAMP - Creation timestamp
```

## 🐛 Troubleshooting

### Images not showing?
- Check if images exist in `uploads/` folder
- Verify file names match database records
- Check file permissions (should be readable)
- System will show colored placeholders if images missing

### Button stays disabled?
- Check if total crystals = selected variant
- Verify all inputs have valid numbers (no negative values)
- Check browser console for JavaScript errors

### Cart not working?
- Verify `cart.php` has the custom items handling code
- Check session is started in `config.php`
- Verify database connection is working

## 📞 Support

If you encounter any issues:
1. Check browser console for JavaScript errors
2. Check PHP error logs
3. Verify database connection
4. Ensure all files are uploaded correctly

## ✅ Testing Checklist

- [ ] Database table created successfully
- [ ] Crystal images uploaded (or placeholders showing)
- [ ] Can select variant (60/120/180)
- [ ] Can select color
- [ ] Can input crystal quantities
- [ ] Progress bar updates in real-time
- [ ] Button disabled when total < variant
- [ ] Button enabled when total = variant
- [ ] Modal shows when total > variant
- [ ] Can add to cart successfully
- [ ] Item appears in cart with correct details
- [ ] Mobile responsive layout works
- [ ] All text in English

## 🎉 Success!

Your POS system now has a complete customization flow! Customers can:
- Choose their preferred crystal variant and price
- Select their favorite tudung color
- Customize their crystal distribution
- Get real-time feedback on their selections
- Add to cart with confidence

Enjoy your new system! 🚀
